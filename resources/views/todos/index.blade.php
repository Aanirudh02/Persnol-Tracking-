<x-app-layout title="To-do">
    @php $link = fn (array $changes = []): string => route('todos.index', array_filter(['tab' => $tab === 'open' ? null : $tab, ...$changes])); @endphp
    <div class="space-y-5">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">To-do</h1>
            <p class="text-sm text-slate-500">What to do, by when, and what is done.</p>
        </div>

        <section class="rc-card" aria-labelledby="todo-form">
            <div class="rc-card-head justify-between">
                <h2 id="todo-form">{{ $editing ? 'Edit task' : 'Add a task' }}</h2>
                @if($editing)<a href="{{ $link() }}" class="hub-more">Cancel</a>@endif
            </div>
            <form method="POST" action="{{ $editing ? route('todos.update', $editing) : route('todos.store') }}" class="lim-form todo-form">
                @csrf
                @if($editing) @method('PUT') @endif
                <label class="todo-title"><span>Task</span>
                    <input type="text" name="title" required maxlength="200" value="{{ old('title', $editing?->title) }}" class="mc-input" @if($editing || request()->boolean('add')) autofocus @endif>
                </label>
                <label><span>Priority</span>
                    <select name="priority" data-native class="mc-input">
                        @foreach(App\Models\TodoTask::PRIORITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('priority', $editing?->priority ?? 'low') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span>End date (optional)</span>
                    <input type="date" name="due_on" value="{{ old('due_on', $editing ? $editing->due_on?->toDateString() : today()->toDateString()) }}" class="mc-input">
                </label>
                <button type="submit" class="mc-save">{{ $editing ? 'Save' : 'Add' }}</button>
            </form>
        </section>

        <nav class="scroll-tabs" aria-label="Tasks">
            @foreach(App\Http\Controllers\TodoController::TABS as $key => $label)
                <a href="{{ route('todos.index', $key === 'open' ? [] : ['tab' => $key]) }}" @class(['ct-tab', 'is-on' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }} <small>{{ $counts[$key] }}</small></a>
            @endforeach
        </nav>

        <section class="rc-card" aria-label="{{ App\Http\Controllers\TodoController::TABS[$tab] }}">
            @if($tasks->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">{{ $tab === 'done' ? 'Nothing is done yet.' : 'Nothing to do.' }}</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>Task</th><th class="rc-w-s">Priority</th><th class="rc-w-l">End date</th><th class="rc-w-l">Status</th><th class="rc-w-act2"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($tasks as $task)
                                <tr>
                                    <td class="rc-name"><span @class(['line-through opacity-60' => $task->done_at])>{{ $task->title }}</span></td>
                                    <td>@if($task->priority === 'high')<b>High</b>@else Low @endif</td>
                                    <td><span @class(['font-semibold text-rose-700' => $task->isLate()])>{{ $task->due_on?->format('D, d M Y') ?? 'No date' }}</span>@if($task->isLate())<small>Late</small>@elseif(! $task->done_at && $task->due_on?->isToday())<small>Today</small>@endif</td>
                                    <td>{{ $task->done_at ? 'Done' : 'Not done' }}@if($task->done_at)<small>{{ $task->done_at->format('d M, g:i A') }}</small>@endif</td>
                                    <td class="rc-act">
                                        <div class="rc-do">
                                            <form method="POST" action="{{ route('todos.toggle', $task) }}">
                                                @csrf
                                                <button type="submit" class="bulk-btn">{{ $task->done_at ? 'Not done' : 'Done' }}</button>
                                            </form>
                                            <x-row-actions label="More">
                                                <x-action-item :href="$link(['edit' => $task->id])">Edit</x-action-item>
                                                <x-action-item :action="route('todos.destroy', $task)" method="DELETE" danger>Delete</x-action-item>
                                            </x-row-actions>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        {{ $tasks->links() }}
    </div>
</x-app-layout>
