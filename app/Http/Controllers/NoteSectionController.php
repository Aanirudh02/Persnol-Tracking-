<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\NoteSection;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NoteSectionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $section = NoteSection::create(['user_id' => $request->user()->id, 'name' => $this->name($request)]);

        return redirect()->route('notes.index', ['tab' => $section->id])->with('success', 'Section '.$section->name.' added.');
    }

    public function update(Request $request, NoteSection $section): RedirectResponse
    {
        abort_if($section->user_id !== $request->user()->id, 403);
        $section->update(['name' => $this->name($request, $section)]);

        return redirect()->route('notes.index', ['tab' => $section->id])->with('success', 'Section renamed.');
    }

    /**
     * Its notes go to My notes, to the section that was picked, or are deleted with it.
     */
    public function destroy(Request $request, NoteSection $section): RedirectResponse
    {
        abort_if($section->user_id !== $request->user()->id, 403);
        $choice = $request->validate(['notes' => ['nullable', Rule::in(['delete', ...NoteSection::query()->where('user_id', $section->user_id)->whereKeyNot($section->id)->pluck('id')])]], ['notes.in' => 'Pick a section from the list.'])['notes'] ?? null;
        $target = is_numeric($choice) ? NoteSection::query()->find($choice) : null;
        $count = $section->notes()->count();

        DB::transaction(function () use ($section, $choice, $target): void {
            if ($choice === 'delete') {
                // One by one, so their photos go too
                $section->notes()->get()->each->delete();
            } else {
                $section->notes()->update(['note_section_id' => $target?->id]);
            }
            $section->delete();
        });

        $notes = match (true) {
            $count === 0 => '',
            $choice === 'delete' => ' Its '.Str::plural('note', $count).($count === 1 ? ' is' : ' are').' deleted too.',
            default => ' Its '.Str::plural('note', $count).($count === 1 ? ' is' : ' are').' in '.($target->name ?? Note::MINE).'.',
        };

        return redirect()->route('notes.index', $target ? ['tab' => $target->id] : [])->with('success', 'Section '.$section->name.' deleted.'.$notes);
    }

    private function name(Request $request, ?NoteSection $section = null): string
    {
        $isTaken = function (string $attribute, mixed $value, Closure $fail) use ($request, $section): void {
            $name = mb_strtolower(trim((string) $value));
            $names = NoteSection::query()->where('user_id', $request->user()->id)->when($section, fn ($query) => $query->whereKeyNot($section->id))->pluck('name')
                ->concat([Note::MINE, 'My Day', 'All']);
            if ($names->contains(fn (string $other): bool => mb_strtolower($other) === $name)) {
                $fail('You already have a section with this name.');
            }
        };

        return trim($request->validate(['name' => ['required', 'string', 'max:40', $isTaken]], ['name.required' => 'Enter a name.'])['name']);
    }
}
