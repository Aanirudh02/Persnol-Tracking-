<x-app-layout title="Notes">
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Notes</h1>
                <p class="text-sm text-slate-500">One page for each day, and your other notes in sections.</p>
            </div>
            <a href="{{ route('notes.create', $section ? ['section' => $section->id] : []) }}" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">+ Add note</a>
        </div>

        <form action="{{ route('notes.index') }}" method="GET" class="flex gap-2" data-no-fe>
            <input type="search" name="search" value="{{ $search }}" placeholder="Search all notes" aria-label="Search all notes" class="mc-input min-w-0 flex-1 sm:max-w-md">
            <button type="submit" class="bulk-btn">Search</button>
        </form>

        <nav class="scroll-tabs" aria-label="Sections">
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ route('notes.index', ['tab' => $key]) }}" @class(['ct-tab', 'is-on' => $search === '' && $tab === (string) $key]) @if($search === '' && $tab === (string) $key) aria-current="page" @endif>{{ $label }} <small>{{ $count }}</small></a>
            @endforeach
        </nav>

        @if($search === '' && $tab === 'day')
            <section class="rc-card" aria-labelledby="my-day">
                <div class="rc-card-head items-center justify-between">
                    <h2 id="my-day">{{ $day->isToday() ? 'Today, ' : '' }}{{ $day->format('D, d M Y') }}</h2>
                    <form method="GET" action="{{ route('notes.index') }}" class="hub-month" data-no-fe>
                        <input type="hidden" name="tab" value="day">
                        <a href="{{ route('notes.index', ['tab' => 'day', 'date' => $day->copy()->subDay()->toDateString()]) }}" class="bulk-btn" aria-label="The day before">&lsaquo;</a>
                        <input type="date" name="date" value="{{ $day->toDateString() }}" max="{{ today()->toDateString() }}" aria-label="Day" onchange="this.value && this.form.submit()">
                        @if($day->isToday())
                            <span class="bulk-btn opacity-40" aria-hidden="true">&rsaquo;</span>
                        @else
                            <a href="{{ route('notes.index', ['tab' => 'day', 'date' => $day->copy()->addDay()->toDateString()]) }}" class="bulk-btn" aria-label="The day after">&rsaquo;</a>
                            <a href="{{ route('notes.index', ['tab' => 'day']) }}" class="bulk-btn">Today</a>
                        @endif
                    </form>
                </div>
                <form method="POST" action="{{ route('notes.day') }}" class="space-y-3 p-4 sm:p-5">
                    @csrf
                    <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                    <label class="block text-sm font-semibold text-slate-700"><span class="mb-1.5 block">How was the day?</span>
                        <textarea name="content" rows="8" maxlength="20000" class="mc-input">{{ old('content', $dayNote?->content) }}</textarea>
                    </label>
                    <button type="submit" class="mc-save">Save</button>
                </form>
            </section>
        @endif

        @if($section && $search === '')
            <details class="rc-card">
                <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-700">Rename or delete this section</summary>
                <div class="flex flex-wrap items-end gap-3 border-t border-slate-100 p-4">
                    <form method="POST" action="{{ route('note-sections.update', $section) }}" class="flex min-w-0 flex-1 basis-64 items-end gap-2">
                        @csrf
                        @method('PUT')
                        <input type="text" name="name" required maxlength="40" value="{{ $section->name }}" aria-label="Section name" class="mc-input min-w-0 flex-1">
                        <button type="submit" class="bulk-btn">Rename</button>
                    </form>
                    <form method="POST" action="{{ route('note-sections.destroy', $section) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="bulk-btn text-rose-700">Delete, keep its notes</button>
                    </form>
                </div>
            </details>
        @endif

        <section class="rc-card" aria-label="{{ $search !== '' ? 'Found notes' : $tabs[$tab][0] }}">
            @if($notes->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">{{ $search !== '' ? 'No note has this text.' : ($tab === 'day' ? 'No day written yet.' : 'No notes here yet.') }}</p>
            @else
                <div class="rc-scroll">
                    <table class="rc note-list">
                        <thead><tr><th class="rc-w-date">Date</th><th>Note</th><th class="rc-w-l">{{ $search !== '' ? 'Section' : 'Tags' }}</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($notes as $note)
                                <tr>
                                    <td>{{ $note->date->format('d M Y') }}@if($note->is_pinned)<small>Pinned</small>@endif</td>
                                    <td class="note-text">
                                        <details>
                                            <summary><b>{{ $note->is_my_day ? $note->date->format('l') : $note->title }}</b><small>{{ Str::limit($note->content, 90) }}</small></summary>
                                            <p>{{ $note->content }}</p>
                                            @if($note->imageUrl())<a href="{{ $note->imageUrl() }}" target="_blank" rel="noopener" class="hub-more">Open photo</a>@endif
                                        </details>
                                    </td>
                                    <td>{{ $search !== '' ? $note->sectionName() : ($note->tags ?: '—') }}</td>
                                    <td class="rc-act">
                                        <x-row-actions label="More">
                                            @if($note->is_my_day)
                                                <x-action-item :href="route('notes.index', ['tab' => 'day', 'date' => $note->date->toDateString()])">Open this day</x-action-item>
                                            @else
                                                <x-action-item :href="route('notes.edit', $note)">Edit or move</x-action-item>
                                                <x-action-item :action="route('notes.pin', $note)">{{ $note->is_pinned ? 'Unpin' : 'Pin' }}</x-action-item>
                                            @endif
                                            <x-action-item :action="route('notes.destroy', $note)" method="DELETE" danger>Delete</x-action-item>
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        {{ $notes->links() }}

        <details class="rc-card" @if($errors->has('name')) open @endif>
            <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-700">+ Add a section</summary>
            <form method="POST" action="{{ route('note-sections.store') }}" class="flex max-w-md items-end gap-2 border-t border-slate-100 p-4">
                @csrf
                <input type="text" name="name" required maxlength="40" placeholder="Name" aria-label="Name of the new section" class="mc-input min-w-0 flex-1">
                <button type="submit" class="bulk-btn">Add</button>
            </form>
        </details>
    </div>
</x-app-layout>
