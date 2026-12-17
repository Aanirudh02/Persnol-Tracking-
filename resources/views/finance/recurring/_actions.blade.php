{{-- The Actions menu of a tracked or stopped item. $mark, $row --}}
@php
    $entryCount = $row['times'];
    $deleteAsk = [
        'title' => 'Delete '.$mark->name.' from recurring?',
        'message' => 'Only the tracking is removed. '.($entryCount > 0 ? 'Its '.$entryCount.' '.Str::plural('entry', $entryCount).' stay.' : ''),
        'field' => 'confirmed',
        'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => $mark->match === App\Models\RecurringMark::ITEM ? 'The app will not suggest it again. You can still add it by hand.' : 'You can add it again later.', 'tone' => 'danger']],
    ];
    $stopOn = ($row['quiet'] && $row['last'] ? $row['last']['date'] : today())->toDateString();
    $startOn = $mark->timing()->isCounted() ? null : $mark->timing()->after(today())->toDateString();
@endphp
<x-row-actions :title="$mark->name">
    @unless($hideOpen ?? false)
        <x-action-item :href="route('recurring.show', $mark)">History</x-action-item>
    @endunless
    @if($mark->isStopped())
        @if($startOn === null)
            <x-action-item :action="route('recurring.start-again', $mark)">Start again</x-action-item>
        @else
            <x-action-item data-rec-open="start" :data-action="route('recurring.start-again', $mark)" :data-name="$mark->name" :data-values="json_encode(['next_date' => $startOn])">Start again</x-action-item>
        @endif
    @else
        <x-action-item :href="App\Services\ComingUpService::addUrl($mark)" note="Opens the form filled in">Add again</x-action-item>
        <x-action-item :href="route('recurring.edit', $mark)">Edit</x-action-item>
        <x-action-item data-rec-open="stop" :data-action="route('recurring.stop', $mark)" :data-name="$mark->name" :data-values="json_encode(['stopped_on' => $stopOn])" note="It moves to Stopped with its history">Stop</x-action-item>
    @endif
    <x-action-item :action="route('recurring.destroy', $mark)" method="DELETE" danger :ask="$deleteAsk">Delete</x-action-item>
</x-row-actions>
