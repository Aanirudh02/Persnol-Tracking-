<x-app-layout title="To-do">
    @php $keep = $tab === 'all' ? [] : ['tab' => $tab]; @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">To-do</h1>
                <p class="text-sm text-slate-500">Change the status in the list. Press a task to see all of it.</p>
            </div>
            <a href="{{ route('todos.create') }}" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">+ Add task</a>
        </div>

        <x-filter-box :action="route('todos.index')" :dates="$dates" :search="$filters['search']" :keep="$keep" :special="App\Http\Controllers\TodoController::DUE" hint="Search title, description, purpose or place">
            <label><span>Priority</span>
                <select name="priority" data-native class="mc-input">
                    <option value="">Any</option>
                    @foreach($priorities as $value => $label)
                        <option value="{{ $value }}" @selected($filters['priority'] === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label><span>For whom</span>
                <select name="for" data-native class="mc-input">
                    <option value="">Anyone</option>
                    @foreach($people as $name)
                        <option value="{{ $name }}" @selected($filters['for'] === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        </x-filter-box>

        <nav class="scroll-tabs" aria-label="Tasks">
            @foreach(App\Http\Controllers\TodoController::TABS as $key => $label)
                <a href="{{ route('todos.index', [...request()->except(['tab', 'page']), ...($key === 'all' ? [] : ['tab' => $key])]) }}" @class(['ct-tab', 'is-on' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }} <small>{{ $counts[$key] }}</small></a>
            @endforeach
        </nav>

        <section class="rc-card" aria-label="{{ App\Http\Controllers\TodoController::TABS[$tab] }}">
            @if($tasks->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing here.</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>Task</th><th class="rc-w-l">For whom</th><th class="rc-w-s">Priority</th><th class="rc-w-l">End date</th><th class="rc-w-l">Status</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($tasks as $task)
                                @php $about = collect([$task->purpose, $task->attachments_count ? $task->attachments_count.' '.Str::plural('photo', $task->attachments_count) : null])->filter()->implode(' · '); @endphp
                                <tr>
                                    <td class="rc-name" data-under="{{ collect([App\Models\TodoTask::STATUSES[$task->status()], $task->due_on ? ($task->isLate() ? 'late: ' : '').$task->due_on->format('d M Y') : null])->filter()->implode(' · ') }}"><a href="{{ route('todos.show', $task) }}">{{ $task->title }}</a>@if($about !== '')<small>{{ $about }}</small>@endif</td>
                                    <td>{{ $task->for_whom ?? '—' }}</td>
                                    <td>@if($task->priority === 'high')<b>High</b>@else{{ $task->priorityName() }}@endif</td>
                                    <td>
                                        <span @class(['font-semibold text-rose-700' => $task->isLate()])>{{ $task->due_on?->format('D, d M Y') ?? 'No date' }}</span>
                                        @if($task->isLate())<small>Late</small>@elseif(! $task->done_at && $task->due_on?->isToday())<small>Today</small>@endif
                                        @if($task->moves)<small>Postponed {{ count($task->moves) }} {{ Str::plural('time', count($task->moves)) }}</small>@endif
                                    </td>
                                    <td><x-todo.status :task="$task" :can-edit="$canEdit" />@if($task->done_at)<small class="mt-1">{{ $task->done_at->format('d M, g:i A') }}</small>@endif</td>
                                    <td class="rc-act">
                                        <x-row-actions :title="$task->title">
                                            <x-action-item :href="route('todos.show', $task)">View</x-action-item>
                                            @if($canEdit && ! $task->done_at)<x-action-item :action="route('todos.status', $task)" :fields="['status' => 'done']">Mark as done</x-action-item>@endif
                                            <x-action-item :href="route('todos.edit', $task)">Edit</x-action-item>
                                            @if($canEdit && ! $task->done_at)<x-todo.later-button :task="$task" role="menuitem" class="ra-item"><span>Postpone</span></x-todo.later-button>@endif
                                            <x-action-item :action="route('todos.destroy', $task)" method="DELETE" danger>Delete</x-action-item>
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        {{ $tasks->links() }}

        @if($canEdit)<x-todo.later-dialog />@endif
    </div>
</x-app-layout>
