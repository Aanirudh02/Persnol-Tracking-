@props(['note', 'section' => false, 'withDate' => false])
{{-- One note in the diary or on a card: its title and start, all of it when pressed, and its actions --}}
<details class="note-text">
    <summary>
        <b>{{ $note->is_my_day ? $note->date->format('l') : $note->title }}</b>
        <small>{{ Str::limit($note->content, 180) }}</small>
    </summary>
    <p>{{ $note->content }}</p>
    @if($note->imageUrl())<img src="{{ $note->imageUrl() }}" alt="Photo of this note" loading="lazy" data-lightbox-img="{{ $note->imageUrl() }}">@endif
</details>
<div class="note-foot">
    <span>{{ collect([$withDate ? $note->date->format('d M Y') : null, $section ? $note->sectionName() : null, $note->tags, $note->image_path ? 'Photo' : null])->filter()->implode(' · ') }}</span>
    <x-row-actions label="More" :title="$note->title">
        @if($note->is_my_day)
            <x-action-item :href="route('notes.index', ['tab' => 'day', 'date' => $note->date->toDateString()])">Open this day</x-action-item>
        @else
            <x-action-item :href="route('notes.edit', $note)">Edit or move</x-action-item>
            <x-action-item :action="route('notes.pin', $note)">{{ $note->is_pinned ? 'Unpin' : 'Pin' }}</x-action-item>
        @endif
        <x-action-item :action="route('notes.destroy', $note)" method="DELETE" danger>Delete</x-action-item>
    </x-row-actions>
</div>
