<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Note;
use App\Models\NoteSection;
use App\Models\Role;
use App\Models\ScooterTrip;
use App\Models\TodoTask;
use App\Models\User;
use App\Services\QuickRecordService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The "+" menu and its way back, notes in sections, and the to-do page.
 */
class QuickRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = $this->person('User');
        $this->actingAs($this->user);
    }

    private function person(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([Role::where('name', $role)->sole()->id]);

        return $user;
    }

    public function test_the_menu_links_to_the_form_of_each_page(): void
    {
        $html = $this->get(route('notes.index', ['tab' => 'normal']))->assertOk()->getContent();
        preg_match('/<nav class="qr-list".*?<\/nav>/s', $html, $menu);
        preg_match_all('/href="([^"]+)"/', $menu[0], $links);
        $this->assertCount(11, $links[1]);
        foreach ($links[1] as $link) {
            $link = html_entity_decode($link);
            $this->assertStringContainsString('back='.urlencode('/notes?tab=normal'), $link);
            $this->get($link)->assertOk();
        }

        $this->actingAs($this->person('Viewer'))->get(route('notes.index'))->assertOk()->assertDontSee('back=', false);
    }

    public function test_after_saving_it_goes_back_to_the_page_plus_was_pressed_on(): void
    {
        $category = ExpenseCategory::create(['name' => 'Eating out', 'user_id' => $this->user->id]);
        $expense = ['amount' => 50, 'date' => '2026-12-19', 'time' => '10:00', 'description' => 'Tea', 'category_id' => $category->id, 'payment_method' => 'Cash', 'paid_by' => 'Me'];
        $form = route('expenses.create', ['back' => '/dashboard?period=week']);

        $this->from($form)->post(route('expenses.store'), $expense)->assertRedirect(url('/dashboard?period=week'))->assertSessionHas('success');
        $this->from($form)->post(route('expenses.store'), [...$expense, 'add_another' => 1])->assertRedirect(route('expenses.create', ['back' => '/dashboard?period=week']));
        $this->from($form)->post(route('expenses.store'), [...$expense, 'amount' => ''])->assertRedirect($form)->assertSessionHasErrors('amount');
        // Without "+" the form does what it always did
        $this->from(route('expenses.create'))->post(route('expenses.store'), $expense)->assertRedirect(route('expenses.index'));
    }

    #[DataProvider('foreignAddresses')]
    public function test_it_never_leaves_the_site(string $address): void
    {
        $this->assertNull(QuickRecordService::safe($address));
        $this->from(route('todos.index').'?back='.urlencode($address))->post(route('todos.store'), ['title' => 'Call', 'priority' => 'low'])->assertRedirect(route('todos.index'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function foreignAddresses(): array
    {
        return ['full address' => ['https://evil.example'], 'two slashes' => ['//evil.example'], 'backslash' => ['/\\evil.example'], 'tab' => ["/\t/evil.example"], 'script' => ['javascript:alert(1)']];
    }

    public function test_trips_and_activities_are_added_on_their_own_pages(): void
    {
        $this->post(route('scooter.start'), ['title' => '', 'from_label' => 'Home', 'stops' => '[{"label":"Bakery"}]'])->assertRedirect(route('scooter.index'));
        $this->assertSame([['label' => 'Bakery']], ScooterTrip::sole()->stops);

        // Two on one day use the same daily record
        foreach (['Gym', 'Study'] as $title) {
            $this->post(route('activities.store'), ['title' => $title, 'date' => '2026-12-18', 'category_id' => ''])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('activities', 2);
    }

    public function test_my_day_is_one_page_per_day(): void
    {
        $this->post(route('notes.day'), ['date' => '2026-12-18', 'content' => 'Exam went well'])->assertSessionHasNoErrors();
        $this->post(route('notes.day'), ['date' => '2026-12-18', 'content' => 'Exam went very well']);
        // From Add note the text is added below
        $this->post(route('notes.store'), ['note_section_id' => 'day', 'date' => '2026-12-18', 'content' => 'Slept early'])->assertSessionHasNoErrors();
        $this->assertSame("Exam went very well\n\nSlept early", Note::sole()->content);
        $this->get(route('notes.index', ['tab' => 'day', 'date' => '2026-12-18']))->assertOk()->assertSee('Fri, 18 Dec 2026')->assertSee('Exam went very well');
        $this->get(route('notes.edit', Note::sole()))->assertRedirect();

        $this->post(route('notes.day'), ['date' => '2026-12-20', 'content' => 'x'])->assertSessionHasErrors('date');
        $this->post(route('notes.day'), ['date' => '2026-12-18', 'content' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notes', 0);
    }

    public function test_notes_are_in_sections_and_old_ones_in_normal_notes(): void
    {
        $this->assertSame(['Lessons', 'Ideas'], NoteSection::where('user_id', $this->user->id)->pluck('name')->all());
        $ideas = NoteSection::where(['user_id' => $this->user->id, 'name' => 'Ideas'])->sole();
        $old = Note::create(['user_id' => $this->user->id, 'title' => 'Wifi code', 'content' => 'abc', 'date' => '2026-12-01']);
        $this->post(route('notes.store'), ['note_section_id' => $ideas->id, 'title' => 'App for shops', 'content' => 'List and bill', 'date' => '2026-12-19'])->assertSessionHasNoErrors();

        $this->get(route('notes.index', ['tab' => 'normal']))->assertOk()->assertSee('Wifi code')->assertDontSee('App for shops');
        $this->get(route('notes.index', ['tab' => $ideas->id]))->assertOk()->assertSee('App for shops')->assertDontSee('Wifi code');
        $this->get(route('notes.index', ['search' => 'bill']))->assertOk()->assertSee('App for shops')->assertDontSee('Wifi code');

        $this->put(route('notes.update', $old), ['note_section_id' => $ideas->id, 'title' => 'Wifi code', 'content' => 'abc', 'date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->assertSame(2, $ideas->notes()->count());

        // Deleting a section keeps its notes
        $this->delete(route('note-sections.destroy', $ideas))->assertSessionHasNoErrors();
        $this->assertSame(2, Note::whereNull('note_section_id')->count());
    }

    public function test_notes_show_as_a_diary_or_as_cards_and_the_last_look_is_kept(): void
    {
        foreach (['Old one' => '2026-11-03', 'New one' => '2026-12-01', 'Pinned one' => '2026-10-05'] as $title => $date) {
            Note::create(['user_id' => $this->user->id, 'title' => $title, 'content' => 'abc', 'date' => $date, 'is_pinned' => $title === 'Pinned one']);
        }

        $this->get(route('notes.index', ['tab' => 'normal']))->assertOk()
            ->assertSee('class="note-day"', false)->assertDontSee('class="note-cards"', false)
            ->assertSeeInOrder(['Pinned one', 'December 2026', 'New one', 'November 2026', 'Old one']);
        $this->get(route('notes.index', ['tab' => 'normal', 'view' => 'cards']))->assertOk()->assertCookie('notes_view', 'cards')
            ->assertSee('class="note-cards"', false)->assertDontSee('class="note-day"', false)
            ->assertSeeInOrder(['Pinned one', 'December 2026', 'New one', 'November 2026', 'Old one']);
        $this->withCookie('notes_view', 'cards')->get(route('notes.index', ['tab' => 'normal']))->assertSee('class="note-cards"', false);
        $this->withCookie('notes_view', 'other')->get(route('notes.index', ['tab' => 'normal']))->assertSee('class="note-day"', false);
    }

    public function test_sections_have_their_own_names_and_owner(): void
    {
        foreach (['', 'ideas', 'my day'] as $name) {
            $this->post(route('note-sections.store'), ['name' => $name])->assertSessionHasErrors('name');
        }
        $this->post(route('note-sections.store'), ['name' => 'Study'])->assertSessionHasNoErrors();
        $other = NoteSection::where('user_id', $this->person('User')->id)->first();
        $this->put(route('note-sections.update', $other), ['name' => 'Mine'])->assertForbidden();
        $this->delete(route('note-sections.destroy', $other))->assertForbidden();
        $this->post(route('notes.store'), ['note_section_id' => $other->id, 'title' => 'x', 'content' => 'x', 'date' => '2026-12-19'])->assertSessionHasErrors('note_section_id');
    }

    public function test_tasks_are_done_or_not_done(): void
    {
        $this->post(route('todos.store'), ['title' => '', 'priority' => 'urgent'])->assertSessionHasErrors(['title', 'priority']);
        $this->post(route('todos.store'), ['title' => 'No date', 'priority' => 'high', 'due_on' => ''])->assertSessionHasNoErrors();
        TodoTask::factory()->for($this->user)->create(['title' => 'Low today', 'due_on' => '2026-12-19']);
        TodoTask::factory()->for($this->user)->create(['title' => 'High today', 'priority' => 'high', 'due_on' => '2026-12-19']);
        $late = TodoTask::factory()->for($this->user)->create(['title' => 'Pay fees', 'due_on' => '2026-12-18']);
        $this->get(route('todos.index'))->assertOk()->assertSeeInOrder(['Pay fees', 'Late', 'High today', 'Low today', 'No date']);

        $this->put(route('todos.update', $late), ['title' => 'Pay college fees', 'priority' => 'high', 'due_on' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->post(route('todos.toggle', $late));
        $this->assertNotNull($late->refresh()->done_at);
        $this->get(route('todos.index'))->assertDontSee('Pay college fees');
        $this->get(route('todos.index', ['tab' => 'done']))->assertOk()->assertSee('Pay college fees')->assertDontSee('High today');
        $this->get(route('todos.index', ['tab' => 'all']))->assertOk()->assertSee('Pay college fees')->assertSee('High today');
        $this->post(route('todos.toggle', $late));
        $this->assertNull($late->refresh()->done_at);

        $this->delete(route('todos.destroy', $late));
        $this->assertModelMissing($late);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('High today');
    }

    public function test_another_persons_tasks_are_closed_and_a_viewer_only_looks(): void
    {
        $task = TodoTask::factory()->create();
        $this->put(route('todos.update', $task), ['title' => 'x', 'priority' => 'low'])->assertForbidden();
        $this->post(route('todos.toggle', $task))->assertForbidden();
        $this->delete(route('todos.destroy', $task))->assertForbidden();

        $this->actingAs($this->person('Viewer'));
        $this->get(route('todos.index'))->assertOk();
        $this->post(route('todos.store'), ['title' => 'x', 'priority' => 'low'])->assertForbidden();
    }
}
