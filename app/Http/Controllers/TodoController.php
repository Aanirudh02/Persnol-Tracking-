<?php

namespace App\Http\Controllers;

use App\Models\TodoTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TodoController extends Controller
{
    public const TABS = ['open' => 'Not done', 'done' => 'Done', 'all' => 'All'];

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $tab = array_key_exists((string) $request->string('tab'), self::TABS) ? (string) $request->string('tab') : 'open';
        $mine = fn () => TodoTask::query()->where('user_id', $userId);
        $counts = ['open' => $mine()->whereNull('done_at')->count(), 'done' => $mine()->whereNotNull('done_at')->count()];

        $tasks = $mine()
            ->when($tab === 'open', fn ($query) => $query->whereNull('done_at'))
            ->when($tab === 'done', fn ($query) => $query->whereNotNull('done_at')->orderByDesc('done_at'))
            // Not done first, then the nearest end date, high before low
            ->when($tab !== 'done', fn ($query) => $query
                ->orderByRaw('CASE WHEN done_at IS NULL THEN 0 ELSE 1 END')
                ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_on')
                ->orderBy('priority'))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('todos.index', [
            'tab' => $tab,
            'tasks' => $tasks,
            'counts' => [...$counts, 'all' => array_sum($counts)],
            'editing' => $request->filled('edit') ? $mine()->whereKey($request->integer('edit'))->first() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        TodoTask::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return redirect()->route('todos.index')->with('success', 'Task added.');
    }

    public function update(Request $request, TodoTask $task): RedirectResponse
    {
        abort_if($task->user_id !== $request->user()->id, 403);
        $task->update($this->validated($request));

        return redirect()->route('todos.index')->with('success', 'Task saved.');
    }

    public function toggle(Request $request, TodoTask $task): RedirectResponse
    {
        abort_if($task->user_id !== $request->user()->id, 403);
        $task->update(['done_at' => $task->done_at === null ? now() : null]);

        return back()->with('success', $task->done_at === null ? 'Back to not done.' : 'Done.');
    }

    public function destroy(Request $request, TodoTask $task): RedirectResponse
    {
        abort_if($task->user_id !== $request->user()->id, 403);
        $task->delete();

        return redirect()->route('todos.index')->with('success', 'Task deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'priority' => ['required', Rule::in(array_keys(TodoTask::PRIORITIES))],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['title.required' => 'Enter what to do.']);
    }
}
