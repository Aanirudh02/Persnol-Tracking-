<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FoodCategory;
use App\Models\IncomeCategory;
use App\Models\Mistake;
use App\Models\MistakeCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccessService;
use App\Services\PermissionTableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Settings for everybody, whose categories someone sees and may use, shared personal categories, and uploads.
 */
class SecurityTest extends TestCase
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

    private function giveSharedSettings(User $user): void
    {
        DB::table('permission_user')->insert(['user_id' => $user->id, 'permission_id' => DB::table('permissions')->where('name', 'shared-settings.edit')->value('id'), 'others' => false, 'allowed' => true]);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function settingsForEverybody(): array
    {
        return [
            'system' => ['settings.system', ['morning_prompt_start' => '06:30']],
            'close-out of income' => ['settings.income-close-out', ['income_close_after_days' => 30]],
            'resync friends' => ['settings.resync-friends', []],
            'payment types of the register' => ['daily-balances.categories', ['categories' => ['Cash']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('settingsForEverybody')]
    public function test_settings_for_everybody_need_their_own_tick(string $route, array $data): void
    {
        $this->actingAs($this->member)->post(route($route), $data)->assertForbidden();

        $this->giveSharedSettings($this->member);
        $this->actingAs($this->member)->post(route($route), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route($route), $data)->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_the_parts_for_everybody_show_only_with_the_tick(): void
    {
        $parts = ['data-tab="dashboard"', 'data-tab="reminders"', 'Food Expense Mapping', 'Close-out of income', 'Resync friends'];
        $settings = $this->actingAs($this->member)->get(route('settings.index'))->assertOk()->assertSee('Money received sources')->assertSee('Manage Categories');
        foreach ($parts as $part) {
            $settings->assertDontSee($part, false);
        }
        $this->get(route('daily-balances.index'))->assertOk()->assertDontSee('id="categories-modal"', false)->assertSee('Reconcile');

        $this->giveSharedSettings($this->member);
        $settings = $this->actingAs($this->member)->get(route('settings.index'))->assertOk();
        foreach ($parts as $part) {
            $settings->assertSee($part, false);
        }
        $this->get(route('daily-balances.index'))->assertOk()->assertSee('id="categories-modal"', false);
    }

    public function test_admin_gives_the_tick_to_a_role_on_the_permissions_page(): void
    {
        $state = json_decode(json_encode(app(PermissionTableService::class)->state()), true);
        foreach ($state['roles'] as $index => $role) {
            if ($role['name'] === 'Family member') {
                $this->assertNotContains('shared-settings.edit', $role['ticks']);
                $state['roles'][$index]['ticks'][] = 'shared-settings.edit';
            }
        }
        // And to one person, without the role
        $viewer = $this->person('Vimal', 'Viewer');
        $state['people'][] = ['id' => $viewer->id, 'role' => (string) Role::where('name', 'Viewer')->value('id'), 'changes' => ['shared-settings.edit' => true]];
        $this->actingAs($this->admin)->post(route('access.save'), ['state' => json_encode($state)])->assertSessionHasNoErrors();

        foreach ([$this->member, $viewer] as $person) {
            $this->assertTrue(app(AccessService::class)->allows($person->refresh(), 'shared-settings.edit'));
        }
        $this->assertSame(0, DB::table('permissions')->where('name', 'shared-settings.view')->count());
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function wrongSettings(): array
    {
        return [
            'a time that is none' => ['morning_prompt_start', '99:99'],
            'a day that is none' => ['weekly_petrol_reminder_day', 'Someday'],
            'a time zone that is none' => ['app_timezone', 'Mars/Base'],
            'neither on nor off' => ['allow_statement_deletion', 'perhaps'],
            'a category that is not there' => ['food_default_expense_category_id', 99999],
            'a part of the page that is not there' => ['finance_dashboard_sections', ['made_up' => 1]],
        ];
    }

    #[DataProvider('wrongSettings')]
    public function test_a_setting_takes_only_a_value_that_fits(string $key, mixed $value): void
    {
        $before = Setting::getVal($key);
        $this->actingAs($this->admin)->post(route('settings.system'), [$key => $value])->assertSessionHasErrors($key);
        $this->assertSame($before, Setting::getVal($key));
    }

    public function test_settings_are_saved_and_unknown_ones_are_not(): void
    {
        $food = ExpenseCategory::create(['name' => 'Groceries', 'user_id' => $this->admin->id]);
        $this->actingAs($this->admin)->post(route('settings.system'), [
            'night_prompt_start' => '21:15', 'food_default_expense_category_id' => $food->id, 'made_up' => 'x', 'allow_statement_deletion' => '0',
            'finance_dashboard_sections' => ['show_wallet_balances' => '0', 'show_friend_overview' => '1'],
        ])->assertSessionHasNoErrors();

        $this->assertSame('21:15', Setting::getVal('night_prompt_start'));
        $this->assertSame($food->id, Setting::getVal('food_default_expense_category_id'));
        $this->assertFalse((bool) Setting::getVal('allow_statement_deletion'));
        $this->assertNull(Setting::where('key', 'made_up')->first());
        // A part that is unticked stays away
        $this->get(route('finance.index'))->assertOk()->assertViewHas('sections', fn (array $sections): bool => ! $sections['show_wallet_balances'] && $sections['show_friend_overview'] && $sections['show_total_expense']);
        $this->post(route('settings.system'), ['food_default_expense_category_id' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_register_takes_only_known_payment_types(): void
    {
        $this->actingAs($this->admin)->post(route('daily-balances.categories'), ['categories' => ['Cash', '<b>Shells</b>']])->assertSessionHasErrors('categories.1');
        $this->assertNull(Setting::where('key', 'daily_register_categories')->first());
    }

    public function test_resync_cannot_be_forced(): void
    {
        Setting::setVal('friends_resynced_at', '2026-01-01 10:00:00');
        $this->actingAs($this->admin)->post(route('settings.resync-friends'), ['force' => 1])->assertSessionHas('info');
    }

    public function test_lists_show_only_own_and_shared_categories(): void
    {
        ExpenseCategory::create(['name' => 'Asha secret', 'user_id' => $this->admin->id]);
        PersonalExpenseCategory::create(['name' => 'Asha secret', 'user_id' => $this->admin->id]);
        FoodCategory::create(['name' => 'Asha secret', 'user_id' => $this->admin->id]);
        ActivityCategory::create(['name' => 'Asha secret', 'user_id' => $this->admin->id]);
        MistakeCategory::create(['name' => 'Asha secret', 'user_id' => $this->admin->id]);
        $pages = ['classification.index' => ['domain' => 'all'], 'statements.index' => [], 'statements.create' => ['type' => 'personal'], 'personal-expenses.create' => [], 'expenses.create' => [],
            'all-expenses.index' => [], 'food.index' => [], 'activities.index' => [], 'activities.create' => [], 'mistakes.index' => [], 'mistakes.create' => [], 'lessons.index' => [], 'lessons.create' => []];

        foreach ($pages as $page => $query) {
            $this->actingAs($this->member)->get(route($page, $query))->assertOk()->assertDontSee('Asha secret');
        }
        $this->actingAs($this->admin)->get(route('personal-expenses.create'))->assertSee('Asha secret');
    }

    public function test_the_category_of_another_person_is_refused(): void
    {
        $personal = PersonalExpenseCategory::create(['name' => 'Hers', 'user_id' => $this->admin->id]);
        $income = IncomeCategory::create(['name' => 'Hers', 'user_id' => $this->admin->id]);
        $activity = ActivityCategory::create(['name' => 'Hers', 'user_id' => $this->admin->id]);
        $mistake = MistakeCategory::create(['name' => 'Hers', 'user_id' => $this->admin->id]);
        $food = FoodCategory::create(['name' => 'Hers', 'user_id' => $this->admin->id]);

        $this->actingAs($this->member);
        $this->post(route('personal-expenses.store'), ['category_id' => $personal->id, 'amount' => 10, 'date' => today()->toDateString()])->assertSessionHasErrors('category_id');
        $this->post(route('income.store'), ['category_id' => $income->id])->assertSessionHasErrors('category_id');
        $this->post(route('activities.store'), ['category_id' => $activity->id, 'title' => 'Walk', 'date' => today()->toDateString()])->assertSessionHasErrors('category_id');
        $this->post(route('mistakes.store'), ['category_id' => $mistake->id])->assertSessionHasErrors('category_id');
        $this->post(route('lessons.store'), ['category_id' => $mistake->id])->assertSessionHasErrors('category_id');
        $this->post(route('food.store'), ['items' => [['item_name' => 'Tea', 'category_id' => $food->id]], 'date' => today()->toDateString()])->assertSessionHasErrors('items.0.category_id');
        $this->assertSame(0, PersonalExpense::count() + Activity::count());
    }

    public function test_old_entries_keep_the_category_of_another_person(): void
    {
        $hers = PersonalExpenseCategory::create(['name' => 'Asha medicines', 'user_id' => $this->admin->id]);
        $old = PersonalExpense::create(['user_id' => $this->member->id, 'category_id' => $hers->id, 'amount' => 50, 'gst_amount' => 0, 'date' => today(), 'time' => '10:00', 'description' => 'Tablets', 'payment_method' => 'Cash', 'is_voluntary' => false]);
        $hersNormal = ExpenseCategory::create(['name' => 'Asha bills', 'user_id' => $this->admin->id]);
        $oldNormal = Expense::create(['user_id' => $this->member->id, 'category_id' => $hersNormal->id, 'amount' => 70, 'gst_amount' => 0, 'date' => today(), 'time' => '10:00', 'description' => 'Light bill', 'payment_method' => 'Cash', 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false]);
        $hersMistake = MistakeCategory::create(['name' => 'Asha habits', 'user_id' => $this->admin->id]);
        $mistake = Mistake::create(['user_id' => $this->member->id, 'category_id' => $hersMistake->id, 'title' => 'Late', 'date' => today(), 'what_happened' => 'a', 'why_happened' => 'b', 'what_should_have_done' => 'c', 'prevention_plan' => 'd', 'severity' => 'Low', 'status' => 'Open']);

        $this->actingAs($this->member);
        $this->get(route('personal-expenses.edit', $old))->assertOk()->assertSee('Asha medicines');
        $this->put(route('personal-expenses.update', $old), ['category_id' => $hers->id, 'amount' => 55, 'date' => today()->toDateString(), 'description' => 'Tablets'])->assertSessionHasNoErrors();
        $this->assertSame([55.0, $hers->id], [(float) $old->refresh()->amount, $old->category_id]);

        $this->get(route('expenses.edit', $oldNormal))->assertOk()->assertSee('Asha bills');
        $this->put(route('expenses.update', $oldNormal), ['category_id' => $hersNormal->id, 'amount' => 75, 'date' => today()->toDateString(), 'description' => 'Light bill', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame([75.0, $hersNormal->id], [(float) $oldNormal->refresh()->amount, $oldNormal->category_id]);

        $this->get(route('mistakes.edit', $mistake))->assertOk()->assertSee('Asha habits');
    }

    public function test_food_is_not_filed_under_the_category_of_another_person(): void
    {
        $hers = ExpenseCategory::create(['name' => 'Asha food', 'user_id' => $this->admin->id]);
        Setting::setVal('food_default_expense_category_id', $hers->id, 'integer');
        $this->actingAs($this->member)->post(route('food.store'), [
            'items' => [['item_name' => 'Dosa', 'amount' => 60, 'quantity' => 1]], 'date' => today()->toDateString(), 'expense_mode' => 'separate', 'payment_method' => 'Cash',
        ])->assertSessionHasNoErrors();

        $category = Expense::where('user_id', $this->member->id)->sole()->category;
        $this->assertSame(['Food', null], [$category->name, $category->user_id]);
    }

    public function test_a_shared_personal_category_is_changed_only_by_admin(): void
    {
        $shared = PersonalExpenseCategory::create(['name' => 'Temple', 'user_id' => null]);
        $own = PersonalExpenseCategory::create(['name' => 'Books', 'user_id' => $this->member->id]);

        $this->actingAs($this->member)->put(route('categories.personal.update', $shared), ['name' => 'Mine now'])->assertForbidden();
        $this->delete(route('categories.personal.destroy', $shared))->assertForbidden();
        $this->put(route('categories.personal.update', $own), ['name' => 'Novels'])->assertSessionHasNoErrors();
        $this->assertSame(['Temple', 'Novels'], [$shared->refresh()->name, $own->refresh()->name]);

        $this->actingAs($this->admin)->put(route('categories.personal.update', $shared), ['name' => 'Temple visits'])->assertSessionHasNoErrors();
        $this->assertSame('Temple visits', $shared->refresh()->name);
    }

    public function test_a_drawing_with_code_in_it_is_not_uploaded(): void
    {
        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        foreach (['image', 'file'] as $field) {
            $this->actingAs($this->member)->postJson(route('media.upload'), [$field => $svg])->assertJsonValidationErrors($field);
        }
    }
}
