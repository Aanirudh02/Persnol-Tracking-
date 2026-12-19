<?php

namespace Tests\Feature;

use App\Models\FamilyMember;
use App\Models\LookupOption;
use App\Models\Role;
use App\Models\TodoTask;
use App\Models\User;
use App\Services\CloudinaryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TodoTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $values
     */
    private function task(array $values = []): TodoTask
    {
        return TodoTask::factory()->for($this->user)->create($values);
    }

    public function test_a_task_is_added_with_all_its_details_and_shown(): void
    {
        FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Amma']);
        $this->get(route('todos.create'))->assertOk()->assertSee('<option value="Amma">', false);
        $this->post(route('todos.store'), ['title' => ''])->assertSessionHasErrors(['title' => 'Enter a title.', 'priority']);

        $details = ['title' => 'Pay fees', 'description' => "Line one\nLine two", 'purpose' => 'Last date', 'for_whom' => 'Amma', 'place' => 'College', 'take_along' => 'ID card', 'priority' => 'medium'];
        $this->post(route('todos.store'), [...$details, 'due_on' => ''])->assertRedirect(route('todos.index'))->assertSessionHasNoErrors();

        $task = TodoTask::sole();
        $this->assertNull($task->due_on);
        $this->get(route('todos.show', $task))->assertOk()->assertSee(['Pay fees', 'Line two', 'Last date', 'Amma', 'College', 'ID card', 'Medium', 'No date']);
        $this->put(route('todos.update', $task), [...$details, 'title' => 'Pay college fees', 'due_on' => '2026-12-21'])->assertRedirect(route('todos.show', $task));
        $this->assertSame('2026-12-21', $task->refresh()->due_on->toDateString());
        $this->get(route('todos.edit', $task))->assertOk()->assertSee('Pay college fees');

        $this->delete(route('todos.destroy', $task))->assertRedirect(route('todos.index'));
        $this->assertModelMissing($task);
    }

    public function test_other_priority_is_typed_and_can_be_kept_for_next_time(): void
    {
        $typed = fn (string $text, int $save = 0): array => ['title' => 'x', 'priority' => 'Other', '_other' => [['field' => 'priority', 'value' => $text, 'save' => $save]]];
        $this->post(route('todos.store'), $typed('Someday'));
        $this->post(route('todos.store'), $typed('Urgent', 1));
        // Typing one of the list is that one
        $this->post(route('todos.store'), $typed('HIGH'));

        $this->assertSame(['Someday', 'Urgent', 'high'], TodoTask::orderBy('id')->pluck('priority')->all());
        $this->assertSame(['Urgent'], LookupOption::where(['type' => 'todo_priority', 'user_id' => $this->user->id])->pluck('name')->all());
        $this->get(route('todos.create'))->assertSee('<option value="Urgent"', false)->assertDontSee('<option value="Someday"', false);
        $this->get(route('todos.index', ['priority' => 'Someday']))->assertOk()->assertViewHas('tasks', fn ($tasks): bool => $tasks->total() === 1);
    }

    public function test_photos_go_to_their_own_folder_and_can_be_removed(): void
    {
        $image = fn (string $name): UploadedFile => UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $this->mock(CloudinaryService::class, fn ($mock) => $mock->shouldReceive('upload')->twice()->withArgs(fn (UploadedFile $file, string $folder): bool => $folder === 'todos')->andReturn('https://example.test/one.png', 'https://example.test/two.png'));

        $this->post(route('todos.store'), ['title' => 'x', 'priority' => 'low', 'images' => [$image('a.png'), $image('b.png')]])->assertSessionHasNoErrors();
        $task = TodoTask::sole();
        $this->get(route('todos.index'))->assertSee('2 photos');
        $this->get(route('todos.show', $task))->assertSee(['one.png', 'two.png']);

        $this->put(route('todos.update', $task), ['title' => 'x', 'priority' => 'low', 'remove_attachment_ids' => [$task->attachments->first()->id]])->assertSessionHasNoErrors();
        $this->get(route('todos.show', $task))->assertDontSee('one.png')->assertSee('two.png');
        $this->delete(route('todos.destroy', $task));
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_postponing_asks_for_a_date_keeps_every_move_and_lasts_until_done(): void
    {
        $task = $this->task(['due_on' => '2026-12-17']);
        $status = fn (array $values) => $this->from(route('todos.index'))->post(route('todos.status', $task), $values);

        $status(['status' => 'postponed'])->assertSessionHasErrors(['due_on' => 'Pick the new date.']);
        $status(['status' => 'postponed', 'due_on' => '2026-12-18'])->assertSessionHasErrors(['due_on' => 'Pick today or a later day.']);
        $status(['status' => 'later'])->assertSessionHasErrors('status');
        $this->assertSame('open', $task->refresh()->status());

        $status(['status' => 'postponed', 'due_on' => '2026-12-20'])->assertRedirect(route('todos.index'));
        $status(['status' => 'postponed', 'due_on' => '2026-12-24']);
        $this->assertSame('postponed', $task->refresh()->status());
        $this->assertSame([['from' => '2026-12-17', 'to' => '2026-12-20'], ['from' => '2026-12-20', 'to' => '2026-12-24']], $task->moves);
        $this->get(route('todos.show', $task))->assertSee(['17 Dec 2026 to 20 Dec 2026', '20 Dec 2026 to 24 Dec 2026']);
        Carbon::setTestNow('2026-12-26 10:00:00');
        $this->get(route('todos.index', ['tab' => 'postponed']))->assertSee(['Late', 'Postponed 2 times']);

        $status(['status' => 'done']);
        $this->assertSame('done', $task->refresh()->status());
        $this->assertCount(2, $task->moves);
        $status(['status' => 'open']);
        $this->assertSame('open', $task->refresh()->status());
        $this->assertNull($task->done_at);
    }

    public function test_the_list_is_in_tabs_the_nearest_and_most_important_first(): void
    {
        $this->task(['title' => 'No day at all', 'priority' => 'high']);
        $this->task(['title' => 'Medium today', 'priority' => 'medium', 'due_on' => '2026-12-19']);
        $this->task(['title' => 'High today', 'priority' => 'high', 'due_on' => '2026-12-19']);
        $this->task(['title' => 'Moved one', 'due_on' => '2026-12-23', 'is_postponed' => true]);
        $this->task(['title' => 'Finished one', 'due_on' => '2026-12-01', 'done_at' => now()]);
        TodoTask::factory()->create(['title' => 'Of someone else']);

        $this->get(route('todos.index'))->assertOk()
            ->assertSeeInOrder(['High today', 'Medium today', 'Moved one', 'No day at all', 'Finished one'])->assertDontSee('Of someone else')
            ->assertViewHas('counts', fn ($counts): bool => $counts->all() === ['all' => 5, 'open' => 3, 'postponed' => 1, 'done' => 1]);
        $this->get(route('todos.index', ['tab' => 'postponed']))->assertSee('Moved one')->assertDontSee('High today');
        $this->get(route('todos.index', ['tab' => 'done']))->assertSee('Finished one')->assertDontSee('Moved one');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('High today');
    }

    /**
     * @param  array<string, string>  $query
     * @param  list<string>  $found
     */
    #[DataProvider('filters')]
    public function test_the_filter_box_narrows_the_list(array $query, array $found, string $period = 'all'): void
    {
        $this->task(['title' => 'Late one', 'due_on' => '2026-12-17', 'priority' => 'high', 'for_whom' => 'Amma']);
        $this->task(['title' => 'Today one', 'due_on' => '2026-12-19', 'place' => 'Library']);
        $this->task(['title' => 'November one', 'due_on' => '2026-11-30', 'done_at' => '2026-11-30 10:00:00']);
        $this->task(['title' => 'Undated one', 'purpose' => 'Avoid the fine']);

        $this->get(route('todos.index', $query))->assertOk()
            ->assertViewHas('tasks', fn ($tasks): bool => $tasks->pluck('title')->sort()->values()->all() === $found)
            ->assertSee('<option value="'.$period.'" selected', false);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: list<string>, 2?: string}>
     */
    public static function filters(): array
    {
        return [
            'a word of any field' => [['search' => 'LIBRARY'], ['Today one']],
            'a word of the purpose' => [['search' => 'fine'], ['Undated one']],
            'priority and person' => [['priority' => 'high', 'for' => 'Amma'], ['Late one']],
            'late' => [['period' => 'late'], ['Late one'], 'late'],
            'no date' => [['period' => 'none'], ['Undated one'], 'none'],
            'today' => [['period' => 'today'], ['Today one'], 'today'],
            'this month' => [['period' => 'month'], ['Late one', 'Today one'], 'month'],
            'last month' => [['period' => 'last_month'], ['November one'], 'last_month'],
            'typed dates' => [['period' => 'custom', 'from_date' => '2026-12-18', 'to_date' => '2026-12-20'], ['Today one'], 'custom'],
            'typed the wrong way round' => [['from_date' => '2026-12-20', 'to_date' => '2026-12-18'], ['Today one'], 'custom'],
            'only an end' => [['to_date' => '2026-12-17'], ['Late one', 'November one'], 'custom'],
            'dates of a whole month are that month' => [['from_date' => '2026-12-01', 'to_date' => '2026-12-31'], ['Late one', 'Today one'], 'month'],
            'not a date' => [['from_date' => '2026-02-31', 'to_date' => 'x'], ['Late one', 'November one', 'Today one', 'Undated one']],
        ];
    }

    public function test_another_persons_task_is_closed_and_a_viewer_only_looks(): void
    {
        $task = TodoTask::factory()->create();
        $this->get(route('todos.show', $task))->assertForbidden();
        $this->get(route('todos.edit', $task))->assertForbidden();
        $this->put(route('todos.update', $task), ['title' => 'x', 'priority' => 'low'])->assertForbidden();
        $this->post(route('todos.status', $task), ['status' => 'done'])->assertForbidden();
        $this->delete(route('todos.destroy', $task))->assertForbidden();

        $viewer = $this->person('Viewer');
        $own = TodoTask::factory()->for($viewer)->create();
        $this->actingAs($viewer);
        $this->get(route('todos.index'))->assertOk()->assertSee($own->title)->assertDontSee('data-todo-status', false);
        $this->post(route('todos.store'), ['title' => 'x', 'priority' => 'low'])->assertForbidden();
        $this->post(route('todos.status', $own), ['status' => 'done'])->assertForbidden();
    }
}
