<x-app-layout :title="$task->title">
    <div class="mx-auto max-w-3xl space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('todos.index') }}" class="hub-more">&larr; To-do</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900 wrap-anywhere">{{ $task->title }}</h1>
            </div>
            <div class="rc-do">
                <a href="{{ route('todos.edit', $task) }}" class="bulk-btn">Edit</a>
                @if($canEdit && ! $task->done_at)<x-todo.later-button :task="$task" class="bulk-btn">Postpone</x-todo.later-button>@endif
                <form method="POST" action="{{ route('todos.destroy', $task) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="bulk-btn is-danger">Delete</button>
                </form>
            </div>
        </div>

        <section class="rc-card facts-card">
            <dl class="facts">
                <div><dt>Status</dt><dd><x-todo.status :task="$task" :can-edit="$canEdit" /></dd></div>
                <div><dt>Priority</dt><dd>{{ $task->priorityName() }}</dd></div>
                <div><dt>End date</dt><dd @class(['font-semibold text-rose-700' => $task->isLate()])>{{ $task->due_on?->format('D, d M Y') ?? 'No date' }}{{ $task->isLate() ? ', late' : '' }}</dd></div>
                @if($task->done_at)<div><dt>Done on</dt><dd>{{ $task->done_at->format('d M Y, g:i A') }}</dd></div>@endif
                @foreach(['Purpose' => $task->purpose, 'For whom' => $task->for_whom, 'Where' => $task->place, 'What to take' => $task->take_along] as $label => $value)
                    @if(filled($value))<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endif
                @endforeach
            </dl>
            @if(filled($task->description))
                <div class="facts-part"><h2>Description</h2><p class="whitespace-pre-line">{{ $task->description }}</p></div>
            @endif
            <x-photo-row :urls="$task->imageUrls()" />
            @if($task->moves)
                <div class="facts-part"><h2>Postponed</h2>
                    @foreach($task->moves as $move)
                        <p>{{ $move['from'] ? Carbon\Carbon::parse($move['from'])->format('d M Y') : 'No date' }} to {{ Carbon\Carbon::parse($move['to'])->format('d M Y') }}</p>
                    @endforeach
                </div>
            @endif
        </section>

        @if($canEdit)<x-todo.later-dialog />@endif
    </div>
</x-app-layout>
