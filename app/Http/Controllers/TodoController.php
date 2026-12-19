<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\Friend;
use App\Models\TodoTask;
use App\Services\AccessService;
use App\Services\AttachmentService;
use App\Services\OptionsService;
use App\Support\DateFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TodoController extends Controller
{
    public const TABS = ['all' => 'All', ...TodoTask::STATUSES];

    /** Choices of Period that are not dates */
    public const DUE = ['late' => 'Late', 'none' => 'No date'];

    private const SEARCHED = ['title', 'description', 'purpose', 'for_whom', 'place', 'take_along'];

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $tab = array_key_exists((string) $request->string('tab'), self::TABS) ? (string) $request->string('tab') : 'all';
        $filters = array_map(fn (string $name): string => trim((string) $request->string($name)), ['search' => 'search', 'priority' => 'priority', 'for' => 'for']);
        $dates = DateFilter::fromRequest($request, self::DUE);

        $mine = fn (): Builder => TodoTask::query()->where('user_id', $userId);
        $matching = fn (): Builder => $this->filtered($mine(), $filters, $dates);
        $tasks = $matching()
            ->withStatus($tab)
            ->withCount('attachments')
            // What is left first, then the nearest end date, high before low; what is done by when it was done
            ->orderByRaw('CASE WHEN done_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('done_at')
            ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_on')
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 WHEN 'low' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('todos.index', [
            'tab' => $tab,
            'filters' => $filters,
            'dates' => $dates,
            'tasks' => $tasks,
            'canEdit' => app(AccessService::class)->allowsHere('todos.edit'),
            'counts' => collect(self::TABS)->map(fn (string $label, string $key): int => $matching()->withStatus($key)->count()),
            'priorities' => TodoTask::PRIORITIES + $mine()->whereNotIn('priority', array_keys(TodoTask::PRIORITIES))->distinct()->orderBy('priority')->pluck('priority', 'priority')->all(),
            'people' => $mine()->whereNotNull('for_whom')->distinct()->orderBy('for_whom')->pluck('for_whom'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new TodoTask(['priority' => 'low', 'due_on' => today()]));
    }

    public function store(Request $request, AttachmentService $attachments): RedirectResponse
    {
        $task = TodoTask::create([...$this->validated($request), 'user_id' => $request->user()->id]);
        $attachments->syncFromRequest($request, $task, 'photo', 'todos');

        return redirect()->route('todos.index')->with('success', 'Task added.');
    }

    public function show(Request $request, TodoTask $task): View
    {
        $this->checkOwner($request, $task);

        return view('todos.show', ['task' => $task->load('attachments'), 'canEdit' => app(AccessService::class)->allowsHere('todos.edit')]);
    }

    public function edit(Request $request, TodoTask $task): View
    {
        $this->checkOwner($request, $task);

        return $this->form($request, $task->load('attachments'));
    }

    public function update(Request $request, TodoTask $task, AttachmentService $attachments): RedirectResponse
    {
        $this->checkOwner($request, $task);
        $task->update($this->validated($request));
        $attachments->syncFromRequest($request, $task, 'photo', 'todos');

        return redirect()->route('todos.show', $task)->with('success', 'Task saved.');
    }

    /**
     * Not done, postponed to another day, or done. Each time it is postponed is kept.
     */
    public function status(Request $request, TodoTask $task): RedirectResponse
    {
        $this->checkOwner($request, $task);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(TodoTask::STATUSES))],
            'due_on' => ['required_if:status,postponed', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['due_on.required_if' => 'Pick the new date.', 'due_on.after_or_equal' => 'Pick today or a later day.']);

        $isPostponed = $validated['status'] === 'postponed';
        $changes = ['done_at' => $validated['status'] === 'done' ? ($task->done_at ?? now()) : null, 'is_postponed' => $isPostponed];
        if ($isPostponed) {
            $changes += ['due_on' => $validated['due_on'], 'moves' => [...($task->moves ?? []), ['from' => $task->due_on?->toDateString(), 'to' => $validated['due_on']]]];
        }
        $task->update($changes);

        return back()->with('success', $isPostponed ? 'Postponed to '.$task->due_on->format('d M Y').'.' : TodoTask::STATUSES[$validated['status']].'.');
    }

    public function destroy(Request $request, TodoTask $task): RedirectResponse
    {
        $this->checkOwner($request, $task);
        $task->delete();

        return redirect()->route('todos.index')->with('success', 'Task deleted.');
    }

    private function form(Request $request, TodoTask $task): View
    {
        return view('todos.form', [
            'task' => $task,
            'people' => $this->people($request->user()->id),
            // Added with "Other" for next time
            'ownPriorities' => array_filter(
                app(OptionsService::class)->names('todo_priority', $request->user()->id),
                fn (string $name): bool => ! in_array(mb_strtolower($name), [...array_keys(TodoTask::PRIORITIES), 'other'], true),
            ),
        ]);
    }

    private function checkOwner(Request $request, TodoTask $task): void
    {
        abort_if($task->user_id !== $request->user()->id, 403);
    }

    /**
     * @param  Builder<TodoTask>  $query
     * @param  array{search: string, priority: string, for: string}  $filters
     * @return Builder<TodoTask>
     */
    private function filtered(Builder $query, array $filters, DateFilter $dates): Builder
    {
        return $query
            ->when($filters['search'], fn (Builder $query, string $text) => $query->where(function (Builder $query) use ($text): void {
                foreach (self::SEARCHED as $column) {
                    $query->orWhereLike($column, "%{$text}%");
                }
            }))
            ->when($filters['priority'], fn (Builder $query, string $priority) => $query->where('priority', $priority))
            ->when($filters['for'], fn (Builder $query, string $name) => $query->where('for_whom', $name))
            ->when($dates->period === 'late', fn (Builder $query) => $query->whereNull('done_at')->whereDate('due_on', '<', today()->toDateString()))
            ->when($dates->period === 'none', fn (Builder $query) => $query->whereNull('due_on'))
            ->when($dates->from, fn (Builder $query, string $date) => $query->whereDate('due_on', '>=', $date))
            ->when($dates->to, fn (Builder $query, string $date) => $query->whereDate('due_on', '<=', $date));
    }

    /**
     * Names to pick from in "For whom": family, friends and those used before.
     *
     * @return Collection<int, string>
     */
    private function people(int $userId): Collection
    {
        return collect(['Me'])
            ->concat(FamilyMember::query()->where('user_id', $userId)->orderBy('name')->pluck('name'))
            ->concat(Friend::query()->where('user_id', $userId)->orderBy('name')->pluck('name'))
            ->concat(TodoTask::query()->where('user_id', $userId)->whereNotNull('for_whom')->distinct()->pluck('for_whom'))
            ->unique(fn (string $name): string => mb_strtolower(trim($name)))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'purpose' => ['nullable', 'string', 'max:200'],
            'for_whom' => ['nullable', 'string', 'max:100'],
            'place' => ['nullable', 'string', 'max:150'],
            'take_along' => ['nullable', 'string', 'max:200'],
            'priority' => ['required', 'string', 'max:100'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            ...AttachmentService::rules(),
        ], ['title.required' => 'Enter a title.', 'images.*.image' => 'Pick a photo.', 'images.*.max' => 'A photo can be 5 MB at most.']);

        // "medium" typed under Other is the Medium of the list
        $known = mb_strtolower(trim($validated['priority']));
        if (isset(TodoTask::PRIORITIES[$known])) {
            $validated['priority'] = $known;
        }

        return Arr::except($validated, ['images', 'remove_attachment_ids']);
    }
}
