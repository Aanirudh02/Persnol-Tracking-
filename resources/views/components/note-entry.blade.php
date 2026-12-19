@props(['note', 'section' => false, 'withDate' => false, 'withPhoto' => false])
{{-- One note in the diary or on a card: its title and start, which open its page, and its actions --}}
@php $photos = $note->imageUrls(); @endphp
<a href="{{ route('notes.show', $note) }}" class="note-text">
    @if($withPhoto && $photos !== [])<img src="{{ $photos[0] }}" alt="" loading="lazy">@endif
    <b>{{ $note->is_my_day ? $note->date->format('l') : $note->title }}</b>
    <small>{{ Str::limit($note->content, 300) }}</small>
</a>
<div class="note-foot">
    <span>{{ collect([$withDate ? $note->date->format('d M Y') : null, $section ? $note->sectionName() : null, $note->tags, $photos !== [] ? count($photos).' '.Str::plural('photo', count($photos)) : null])->filter()->implode(' · ') }}</span>
    <x-row-actions label="More" :title="$note->title">
        <x-action-item :href="route('notes.show', $note)">View</x-action-item>
        <x-action-item :href="route('notes.edit', $note)">Edit</x-action-item>
        @unless($note->is_my_day)<x-action-item :action="route('notes.pin', $note)">{{ $note->is_pinned ? 'Unpin' : 'Pin' }}</x-action-item>@endunless
        <x-action-item :action="route('notes.destroy', $note)" method="DELETE" danger>Delete</x-action-item>
    </x-row-actions>
</div>
