@props(['task'])
{{-- Opens the question for the new date (resources/js/recurring.js, initDialogs) --}}
@php $next = ($task->due_on?->isFuture() ? $task->due_on->copy() : today())->addDay(); @endphp
<button type="button" data-rec-open="later" data-action="{{ route('todos.status', $task) }}" data-name="{{ $task->title }}" data-values="{{ json_encode(['due_on' => $next->toDateString()]) }}" {{ $attributes }}>{{ $slot }}</button>
