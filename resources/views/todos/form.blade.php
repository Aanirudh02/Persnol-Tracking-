<x-app-layout :title="$task->exists ? 'Edit task' : 'Add task'">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ $task->exists ? route('todos.show', $task) : route('todos.index') }}" class="hub-more">&larr; {{ $task->exists ? 'Back' : 'To-do' }}</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $task->exists ? 'Edit task' : 'Add task' }}</h1>
        </div>
        <section class="rc-card">
            <form method="POST" action="{{ $task->exists ? route('todos.update', $task) : route('todos.store') }}" enctype="multipart/form-data" class="add-form">
                @csrf
                @if($task->exists) @method('PUT') @endif
                <label class="is-wide"><span>Title</span>
                    <input type="text" name="title" required maxlength="200" value="{{ old('title', $task->title) }}" class="mc-input" @unless($task->exists) autofocus @endunless>
                </label>
                <label class="is-wide"><span>Description (optional)</span>
                    <textarea name="description" rows="4" maxlength="20000" class="mc-input">{{ old('description', $task->description) }}</textarea>
                </label>
                <label><span>Purpose (optional)</span>
                    <input type="text" name="purpose" maxlength="200" value="{{ old('purpose', $task->purpose) }}" placeholder="Why it matters" class="mc-input">
                </label>
                <label><span>For whom (optional)</span>
                    <input type="text" name="for_whom" maxlength="100" list="todo-people" value="{{ old('for_whom', $task->for_whom) }}" placeholder="Me, family or a friend" autocomplete="off" class="mc-input">
                    <datalist id="todo-people">@foreach($people as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
                </label>
                <label><span>Where (optional)</span>
                    <input type="text" name="place" maxlength="150" value="{{ old('place', $task->place) }}" class="mc-input">
                </label>
                <label><span>What to take (optional)</span>
                    <input type="text" name="take_along" maxlength="200" value="{{ old('take_along', $task->take_along) }}" placeholder="ID card, money, bag" class="mc-input">
                </label>
                <div class="add-field">
                    <label for="todo-priority"><span>Priority</span></label>
                    <select id="todo-priority" name="priority" data-native data-current="{{ old('priority', $task->priority) }}" class="mc-input">
                        @foreach([...App\Models\TodoTask::PRIORITIES, ...array_combine($ownPriorities, $ownPriorities), 'Other' => 'Other'] as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('priority', $task->priority) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="add-field"><span>End date (optional)</span>
                    <input type="date" name="due_on" value="{{ old('due_on', $task->due_on?->toDateString()) }}" class="mc-input">
                </label>
                <x-attachments-field :record="$task" label="Photos (optional)" class="is-wide" />
                <button type="submit" class="mc-save is-wide">Save</button>
            </form>
        </section>
    </div>
</x-app-layout>
