<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\Income;
use App\Models\Note;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessService;
use App\Services\PermissionTableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Permissions by role and by person, on every page, for own records and for another person's.
 */
class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->person('Asha', 'Admin');
        $this->member = $this->person('Ravi', 'User');
    }

    private function person(string $name, string $role): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true]);
        $user->roles()->sync([Role::where('name', $role)->sole()->id]);

        return $user;
    }

    /**
     * Saves the Permissions page with changes to what it shows now.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function saveTable(callable $change): TestResponse
    {
        $state = json_decode(json_encode(app(PermissionTableService::class)->state()), true);

        return $this->actingAs($this->admin)->post(route('access.save'), ['state' => json_encode($change($state))]);
    }

    /**
     * @param  array<string, bool>  $changes
     * @param  list<int>  $reach
     */
    private function changePerson(User $user, array $changes, array $reach = [], bool $everyone = false): void
    {
        $this->saveTable(function (array $state) use ($user, $changes, $reach, $everyone): array {
            foreach ($state['people'] as $index => $person) {
                if ($person['id'] === $user->id) {
                    $state['people'][$index] = [...$person, 'changes' => $changes, 'reach' => $reach, 'everyone' => $everyone];
                }
            }

            return $state;
        })->assertSessionHasNoErrors();
        $user->refresh();
    }

    private function expense(User $user, string $description = 'Tea', float $amount = 20): Expense
    {
        return Expense::create([
            'user_id' => $user->id, 'category_id' => ExpenseCategory::firstOrCreate(['name' => 'Food', 'user_id' => null])->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => today(), 'time' => '10:00',
            'description' => $description, 'payment_method' => 'Cash', 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false,
        ]);
    }

    public function test_every_route_belongs_to_a_page(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true) || $route->getName() === 'logout') {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->assertNotNull($route->getName(), $route->uri().' needs a name');
                $needs = AccessService::needs($route->getName(), $method);
                $this->assertNotNull($needs, $route->getName().' is not on any page in AccessService::PAGES');
                foreach (preg_split('/[|&]/', $needs, -1, PREG_SPLIT_NO_EMPTY) as $tick) {
                    $this->assertContains($tick, AccessService::allTicks(), $route->getName());
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(280, $checked);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        // Settings for everybody is a part of other pages, so it has no View
        $pages = array_keys(array_filter(AccessService::PAGES, fn (array $page): bool => in_array('view', $page[2], true)));

        return array_map(fn (string $page): array => [$page], array_combine($pages, $pages));
    }

    #[DataProvider('pages')]
    public function test_a_page_opens_only_with_its_view_tick(string $page): void
    {
        $route = AccessService::PAGES[$page][3];
        $this->actingAs($this->member)->get(route($route))->assertOk();

        $this->changePerson($this->member, ["{$page}.view" => false]);
        $response = $this->actingAs($this->member)->get(route($route));
        $page === 'dashboard' ? $response->assertRedirect(route('calendar')) : $response->assertForbidden();
    }

    public function test_every_page_opens_with_another_persons_records(): void
    {
        $this->expense($this->member, 'Bus ticket');
        $this->actingAs($this->admin)->get(route('access.person', [$this->member, 'page' => 'dashboard']))->assertRedirect(route('dashboard'));
        foreach (AccessService::PAGES as $page => [, , , $route]) {
            $response = $this->get(route($route))->assertOk();
            in_array($page, AccessService::OWN_ONLY, true) ? $response->assertDontSee('You are working with') : $response->assertSee("You are working with Ravi's records", false);
        }
        $this->get(route('logout'))->assertStatus(405);
    }

    public function test_without_a_tick_every_request_is_refused(): void
    {
        $empty = $this->person('Empty', 'User');
        $this->changePerson($empty, array_fill_keys(array_filter(AccessService::allTicks(), fn (string $tick): bool => ! str_contains($tick, '@')), false));
        $this->actingAs($empty);
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! in_array('auth', $route->gatherMiddleware(), true) || $name === 'logout' || AccessService::needs($name, $route->methods()[0]) === '') {
                continue;
            }
            $wheres = $route->wheres;
            $url = preg_replace_callback('/\{(\w+)\??\}/', fn (array $part): string => isset($wheres[$part[1]]) && ! str_starts_with($wheres[$part[1]], '[') ? explode('|', $wheres[$part[1]])[0] : '1', $route->uri());
            $response = $this->call($route->methods()[0], '/'.$url);
            $name === 'dashboard' || $this->assertSame(403, $response->status(), $name.' '.$response->exception?->getMessage());
        }
        // The own account stays open
        $this->get(route('search'))->assertOk();
    }

    public function test_viewer_looks_but_does_not_change(): void
    {
        $viewer = $this->person('Vimal', 'Viewer');
        $expense = $this->expense($viewer);
        $this->actingAs($viewer);
        $this->get(route('expenses.index'))->assertOk()->assertSee('Tea')->assertSee('access-rules');
        $this->get(route('expenses.create'))->assertForbidden();
        $this->post(route('expenses.store'), [])->assertForbidden();
        $this->put(route('expenses.update', $expense), [])->assertForbidden();
        $this->delete(route('expenses.destroy', $expense))->assertForbidden();
        $this->assertNotSoftDeleted($expense);
    }

    public function test_deleting_many_needs_the_delete_tick(): void
    {
        $expense = $this->expense($this->member);
        $this->changePerson($this->member, ['expenses.delete' => false]);
        $this->actingAs($this->member)->postJson(route('expenses.bulk.apply'), ['action' => 'delete', 'ids' => [$expense->id]])->assertForbidden();
        $this->postJson(route('expenses.bulk.apply'), ['action' => 'archive', 'ids' => [$expense->id]])->assertOk();
    }

    public function test_only_admin_opens_the_permissions_page(): void
    {
        $this->actingAs($this->member)->get(route('access.index'))->assertForbidden();
        $this->post(route('access.save'), ['state' => '{}'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('access.index'))->assertOk()->assertSee('Family member');
    }

    public function test_a_role_is_added_renamed_and_deleted(): void
    {
        $this->saveTable(function (array $state): array {
            $state['roles'][] = ['key' => 'new-1', 'name' => 'Helper', 'ticks' => ['notes.edit', 'made.up', 'food.view']];
            $state['people'] = array_map(fn (array $person): array => $person['id'] === $this->member->id ? [...$person, 'role' => 'new-1'] : $person, $state['people']);

            return $state;
        })->assertSessionHasNoErrors();

        // Edit brings View along, and what does not exist is left out
        $this->actingAs($this->member)->get(route('notes.index'))->assertOk();
        $this->post(route('notes.store'), [])->assertForbidden();
        $this->get(route('expenses.index'))->assertForbidden();
        $helper = Role::where('display_name', 'Helper')->sole();
        $this->assertSame(3, $helper->permissions()->count());

        $without = function (array $state) use ($helper): array {
            $state['roles'] = array_values(array_filter($state['roles'], fn (array $role): bool => $role['key'] !== (string) $helper->id));

            return $state;
        };
        $this->saveTable($without)->assertSessionHasErrors('state');
        $this->member->roles()->sync([Role::where('name', 'User')->sole()->id]);
        $this->saveTable($without)->assertSessionHasNoErrors();
        $this->assertModelMissing($helper);
        $this->assertGreaterThan(0, AuditLog::where('module', 'permissions')->count());
    }

    public function test_the_last_admin_and_the_ready_roles_stay(): void
    {
        $familyMember = (string) Role::where('name', 'User')->sole()->id;
        $this->saveTable(function (array $state) use ($familyMember): array {
            $state['people'] = array_map(fn (array $person): array => [...$person, 'role' => $familyMember], $state['people']);

            return $state;
        })->assertSessionHasErrors('state');
        $this->assertTrue($this->admin->fresh()->isAdmin());

        $this->saveTable(function (array $state): array {
            $state['roles'] = array_values(array_filter($state['roles'], fn (array $role): bool => $role['name'] !== 'Viewer'));

            return $state;
        })->assertSessionHasErrors('state');
        $this->saveTable(function (array $state): array {
            $state['roles'][] = ['key' => 'new-1', 'name' => 'viewer', 'ticks' => []];

            return $state;
        })->assertSessionHasErrors('state');
        $this->saveTable(fn (): array => [])->assertSessionHasErrors('state');
        $this->assertSame(3, Role::count());
    }

    public function test_a_persons_own_change_wins_over_the_role_and_is_kept_only_when_different(): void
    {
        $this->changePerson($this->member, ['notes.delete' => false, 'notes.edit' => true]);
        $this->assertSame(1, DB::table('permission_user')->count());
        $note = Note::create(['user_id' => $this->member->id, 'title' => 'Mine', 'content' => 'x', 'date' => today()]);
        $this->actingAs($this->member)->delete(route('notes.destroy', $note))->assertForbidden();
        $this->get(route('notes.index'))->assertOk();
    }

    public function test_another_persons_record_is_not_opened_by_its_address(): void
    {
        $expense = $this->expense($this->admin);
        $friend = Friend::create(['user_id' => $this->admin->id, 'name' => 'Kumar']);
        $income = Income::create(['user_id' => $this->admin->id, 'amount' => 10, 'source' => 'Gift', 'date' => today(), 'time' => '10:00', 'payment_method' => 'Cash']);
        $this->actingAs($this->member);
        foreach ([route('expenses.show', $expense), route('expenses.edit', $expense), route('friends.show', $friend), route('income.show', $income), route('income.edit', $income)] as $url) {
            $this->assertContains($this->get($url)->status(), [403, 404], $url);
        }
    }

    public function test_other_peoples_records_need_the_tick_and_the_reach(): void
    {
        $mother = $this->person('Mother', 'User');
        $uncle = $this->person('Uncle', 'User');
        $expense = $this->expense($mother, 'Vegetables', 400);
        $this->expense($this->member, 'Bus ticket');
        $open = fn (User $who) => $this->actingAs($this->member)->get(route('access.person', [$who, 'page' => 'expenses.index']));

        // The tick alone, without reach
        $this->changePerson($this->member, ['expenses.view@others' => true]);
        $open($mother)->assertForbidden();

        $this->changePerson($this->member, ['expenses.view@others' => true], [$mother->id]);
        $open($uncle)->assertForbidden();
        $this->actingAs($this->member)->get(route('expenses.index'))->assertSee('Bus ticket')->assertDontSee('Vegetables')->assertSee('Records of');
        $open($mother)->assertRedirect(route('expenses.index'));
        $this->get(route('expenses.index'))->assertOk()->assertSee('Vegetables')->assertDontSee('Bus ticket')->assertSee("You are working with Mother's records", false);
        $this->get(route('expenses.show', $expense))->assertOk();
        // View only: nothing is changed, and pages without the tick stay on the own records
        $this->delete(route('expenses.destroy', $expense), ['_person' => $mother->id])->assertForbidden();
        $this->get(route('income.index'))->assertOk()->assertDontSee('You are working with');

        // Taken away again
        $this->changePerson($this->member, []);
        $this->actingAs($this->member)->get(route('expenses.index'))->assertSee('Bus ticket')->assertDontSee('Vegetables');
    }

    public function test_a_form_saves_for_the_person_it_was_opened_for(): void
    {
        $mother = $this->person('Mother', 'User');
        $this->changePerson($this->member, ['notes.create@others' => true], [], true);
        $note = ['title' => 'Call the doctor', 'content' => 'On Monday', 'date' => today()->toDateString()];
        $this->actingAs($this->member)->get(route('access.person', [$mother, 'page' => 'notes.index']));
        $this->get(route('notes.index'))->assertOk()->assertSee('name="_person" value="'.$mother->id.'"', false);

        $this->post(route('notes.store'), [...$note, '_person' => $mother->id])->assertSessionHasNoErrors();
        $this->assertSame($mother->id, Note::sole()->user_id);
        // Opened in another tab for the own records
        $this->post(route('notes.store'), [...$note, '_person' => $this->member->id]);
        $this->assertSame(1, Note::where('user_id', $this->member->id)->count());
        // Someone out of reach, or a page without the tick, saves nothing anywhere
        $this->post(route('income.store'), ['_person' => $mother->id])->assertForbidden();
        $this->post(route('notes.store'), [...$note, '_person' => 99999])->assertForbidden();
        $this->assertSame(2, Note::count());
        $this->assertAuthenticatedAs($this->member);
    }

    public function test_working_for_an_admin_gives_no_admin_rights_and_is_written_down(): void
    {
        $this->changePerson($this->member, ['expenses.view@others' => true, 'expenses.edit@others' => true, 'expenses.delete@others' => true], [$this->admin->id]);
        $locked = $this->expense($this->admin);
        $locked->forceFill(['is_locked' => true])->save();
        $open = $this->expense($this->admin, 'Coffee');
        $this->actingAs($this->member)->get(route('access.person', [$this->admin, 'page' => 'expenses.index']));
        $this->get(route('access.index'))->assertForbidden();
        $this->delete(route('expenses.destroy', $locked), ['_person' => $this->admin->id]);
        $this->assertNotSoftDeleted($locked);

        $this->delete(route('expenses.destroy', $open), ['_person' => $this->admin->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Expense::count());
        $log = AuditLog::where('module', 'expense')->where('record_id', $open->id)->latest('id')->firstOrFail();
        $this->assertSame([$this->admin->id, $this->member->id], [(int) $log->user_id, (int) $log->acted_by_id]);
    }
}
