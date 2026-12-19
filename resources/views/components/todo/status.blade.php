@props(['task', 'canEdit' => true])
{{-- The status of a task as a list that saves when it is changed (resources/js/todos.js). Needs x-todo.later-dialog on the page --}}
@if($canEdit)
    <form method="POST" action="{{ route('todos.status', $task) }}" data-no-fe>
        @csrf
        <select name="status" data-native autocomplete="off" data-todo-status="{{ $task->status() }}" class="todo-status is-{{ $task->status() }}" aria-label="Status of {{ $task->title }}">
            @foreach(App\Models\TodoTask::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected($task->status() === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <x-todo.later-button :task="$task" hidden />
    </form>
@else
    {{ App\Models\TodoTask::STATUSES[$task->status()] }}
@endif
