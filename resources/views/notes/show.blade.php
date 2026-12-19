<x-app-layout :title="$note->title">
    <div class="mx-auto max-w-3xl space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('notes.index', ['tab' => $note->tab()]) }}" class="hub-more">&larr; {{ $note->sectionName() }}</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900 wrap-anywhere">{{ $note->title }}</h1>
            </div>
            <div class="rc-do">
                <a href="{{ route('notes.edit', $note) }}" class="bulk-btn">Edit</a>
                @unless($note->is_my_day)
                    <form method="POST" action="{{ route('notes.pin', $note) }}">
                        @csrf
                        <button type="submit" class="bulk-btn">{{ $note->is_pinned ? 'Unpin' : 'Pin' }}</button>
                    </form>
                @endunless
                <form method="POST" action="{{ route('notes.destroy', $note) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="bulk-btn is-danger">Delete</button>
                </form>
            </div>
        </div>

        <section class="rc-card facts-card">
            <dl class="facts">
                <div><dt>Date</dt><dd>{{ $note->date->format('D, d M Y') }}</dd></div>
                <div><dt>Section</dt>
                    <dd>
                        @if($canEdit && ! $note->is_my_day)
                            <form method="POST" action="{{ route('notes.move', $note) }}" class="note-move" data-no-fe>
                                @csrf
                                <select name="note_section_id" data-native autocomplete="off" onchange="this.form.requestSubmit()" aria-label="Section of this note" class="mc-input">
                                    <option value="" @selected($note->note_section_id === null)>{{ App\Models\Note::MINE }}</option>
                                    @foreach($sections as $section)
                                        <option value="{{ $section->id }}" @selected($note->note_section_id === $section->id)>{{ $section->name }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @else
                            {{ $note->sectionName() }}
                        @endif
                    </dd>
                </div>
                @if(filled($note->tags))<div><dt>Tags</dt><dd>{{ $note->tags }}</dd></div>@endif
                @if($note->is_pinned)<div><dt>Pinned</dt><dd>Stays at the top</dd></div>@endif
            </dl>
            <p class="note-full">{{ $note->content }}</p>
            <x-photo-row :urls="$note->imageUrls()" />
        </section>
    </div>
</x-app-layout>
