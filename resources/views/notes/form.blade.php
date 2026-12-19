<x-app-layout :title="$note->exists ? 'Edit note' : 'Add note'">
    <div class="mx-auto max-w-2xl space-y-5">
        <div>
            <a href="{{ route('notes.index') }}" class="hub-more">&larr; Notes</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $note->exists ? 'Edit note' : 'Add note' }}</h1>
        </div>
        <section class="rc-card">
            <form method="POST" action="{{ $note->exists ? route('notes.update', $note) : route('notes.store') }}" enctype="multipart/form-data" class="add-form">
                @csrf
                @if($note->exists) @method('PUT') @endif
                <label><span>Section</span>
                    <select name="note_section_id" data-native class="mc-input">
                        @unless($note->exists)<option value="day" @selected(old('note_section_id') === 'day')>My Day (added to that day's page)</option>@endunless
                        <option value="" @selected(blank(old('note_section_id', $note->note_section_id)))>Normal notes</option>
                        @foreach($sections as $section)
                            <option value="{{ $section->id }}" @selected((string) old('note_section_id', $note->note_section_id) === (string) $section->id)>{{ $section->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span>Date</span>
                    <input type="date" name="date" required value="{{ old('date', $note->date->toDateString()) }}" class="mc-input">
                </label>
                <label class="is-wide" data-not-day><span>Title</span>
                    <input type="text" name="title" required maxlength="200" value="{{ old('title', $note->title) }}" class="mc-input">
                </label>
                <label class="is-wide"><span>Text</span>
                    <textarea name="content" required rows="7" class="mc-input">{{ old('content', $note->content) }}</textarea>
                </label>
                <label data-not-day><span>Tags (optional)</span>
                    <input type="text" name="tags" maxlength="200" value="{{ old('tags', $note->tags) }}" class="mc-input">
                </label>
                <label data-not-day><span>{{ $note->image_path ? 'Another photo instead' : 'Photo' }} (optional)</span>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="mc-input">
                </label>
                <label class="is-check is-wide" data-not-day><input type="checkbox" name="is_pinned" value="1" @checked(old('is_pinned', $note->is_pinned))> <span>Pin to the top</span></label>
                <button type="submit" class="mc-save is-wide">Save</button>
            </form>
        </section>
    </div>
    <script>
        (function () {
            const section = document.querySelector('[name="note_section_id"]');
            const paint = () => document.querySelectorAll('[data-not-day]').forEach((label) => {
                label.hidden = section.value === 'day';
                label.querySelector('input').disabled = label.hidden;
            });
            section.addEventListener('change', paint);
            paint();
        })();
    </script>
</x-app-layout>
