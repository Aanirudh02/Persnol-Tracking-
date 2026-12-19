<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\NoteSection;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
     * Its notes go to My notes, none is deleted.
     */
    public function destroy(Request $request, NoteSection $section): RedirectResponse
    {
        abort_if($section->user_id !== $request->user()->id, 403);
        $section->notes()->update(['note_section_id' => null]);
        $section->delete();

        return redirect()->route('notes.index')->with('success', 'Section '.$section->name.' deleted. Its notes are in My notes.');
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
