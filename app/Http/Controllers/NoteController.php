<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\NoteSection;
use App\Services\CloudinaryService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Notes in tabs: My Day (one page per day), Normal notes (no section) and the person's own sections.
 */
class NoteController extends Controller
{
    /** The first is the default; the last one used is remembered in the browser */
    public const VIEWS = ['diary' => 'Diary', 'cards' => 'Cards'];

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $mine = fn () => Note::query()->where('user_id', $userId);
        $sections = NoteSection::query()->where('user_id', $userId)->withCount('notes')->orderBy('id')->get()->keyBy('id');
        $tabs = [
            'day' => ['My Day', $mine()->where('is_my_day', true)->count()],
            'normal' => ['Normal notes', $mine()->where('is_my_day', false)->whereNull('note_section_id')->count()],
        ] + $sections->map(fn (NoteSection $section): array => [$section->name, $section->notes_count])->all();
        $tab = array_key_exists((string) $request->string('tab'), $tabs) ? (string) $request->string('tab') : 'day';
        $search = trim((string) $request->string('search'));
        $day = $this->day((string) $request->string('date'));
        $view = (string) $request->string('view');
        if (isset(self::VIEWS[$view])) {
            Cookie::queue(Cookie::forever('notes_view', $view));
        } else {
            $view = isset(self::VIEWS[(string) $request->cookie('notes_view')]) ? (string) $request->cookie('notes_view') : 'diary';
        }

        $notes = $mine()
            ->with('section')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhere('content', 'like', "%{$search}%")
                ->orWhere('tags', 'like', "%{$search}%")))
            ->when($search === '' && $tab === 'day', fn ($query) => $query->where('is_my_day', true))
            ->when($search === '' && $tab === 'normal', fn ($query) => $query->where('is_my_day', false)->whereNull('note_section_id'))
            ->when($search === '' && $sections->has($tab), fn ($query) => $query->where('note_section_id', $tab))
            ->orderByDesc('is_pinned')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('notes.index', [
            'notes' => $notes,
            'tabs' => $tabs,
            'tab' => $tab,
            'section' => $sections->get($tab),
            'search' => $search,
            'day' => $day,
            'dayNote' => $this->dayNote($userId, $day),
            'view' => $view,
        ]);
    }

    public function create(Request $request): View
    {
        $sections = $this->sections($request);

        return view('notes.form', [
            'note' => new Note(['date' => today(), 'note_section_id' => $sections->firstWhere('id', $request->integer('section'))?->id]),
            'sections' => $sections,
        ]);
    }

    public function edit(Request $request, Note $note): View|RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        if ($note->is_my_day) {
            return redirect()->route('notes.index', ['tab' => 'day', 'date' => $note->date->toDateString()]);
        }

        return view('notes.form', ['note' => $note, 'sections' => $this->sections($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->input('note_section_id') === 'day') {
            $validated = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'content' => ['required', 'string']], ['date.before_or_equal' => 'My Day is for today or an earlier day.']);
            $day = Carbon::parse($validated['date']);
            $before = $this->dayNote($request->user()->id, $day)?->content;
            $this->saveDay($request->user()->id, $day, ($before === null ? '' : rtrim($before)."\n\n").$validated['content']);

            return redirect()->route('notes.index', ['tab' => 'day', 'date' => $day->toDateString()])->with('success', 'Added to My Day.');
        }

        $note = Note::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return redirect()->route('notes.index', ['tab' => $note->note_section_id ?? 'normal'])->with('success', 'Note saved.');
    }

    /**
     * The page of one day. Emptying it removes it.
     */
    public function saveMyDay(Request $request): RedirectResponse
    {
        $validated = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'content' => ['nullable', 'string']]);
        $day = Carbon::parse($validated['date']);
        $this->saveDay($request->user()->id, $day, (string) ($validated['content'] ?? ''));

        return redirect()->route('notes.index', ['tab' => 'day', 'date' => $day->toDateString()])->with('success', 'Day saved.');
    }

    public function togglePin(Request $request, Note $note): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        $note->update(['is_pinned' => ! $note->is_pinned]);

        return back()->with('success', $note->is_pinned ? 'Note pinned!' : 'Note unpinned.');
    }

    public function update(Request $request, Note $note): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        $note->update($this->validated($request));

        return redirect()->route('notes.index', ['tab' => $note->is_my_day ? 'day' : ($note->note_section_id ?? 'normal')])->with('success', 'Note updated!');
    }

    public function destroy(Request $request, Note $note): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        $tab = $note->is_my_day ? 'day' : ($note->note_section_id ?? 'normal');
        $note->delete();

        return redirect()->route('notes.index', ['tab' => $tab])->with('success', 'Note deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => 'required|string|max:200',
            'content' => 'required|string',
            'date' => 'required|date',
            'tags' => 'nullable|string|max:200',
            'is_pinned' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'note_section_id' => ['sometimes', 'nullable', 'integer', Rule::exists('note_sections', 'id')->where('user_id', $request->user()->id)],
        ], ['note_section_id.exists' => 'Pick a section from the list.']);
        unset($validated['image']);
        if ($request->hasFile('image')) {
            $validated['image_path'] = app(CloudinaryService::class)->upload($request->file('image'), 'notes');
        }

        return [...$validated, 'is_pinned' => $request->boolean('is_pinned')];
    }

    /**
     * @return Collection<int, NoteSection>
     */
    private function sections(Request $request): Collection
    {
        return NoteSection::query()->where('user_id', $request->user()->id)->orderBy('id')->get()->toBase();
    }

    private function day(string $date): CarbonInterface
    {
        $day = preg_match('/^\d{4}-\d\d-\d\d$/', $date) === 1 ? rescue(fn (): Carbon => Carbon::parse($date), null, false) : null;

        return $day === null || $day->isFuture() ? today() : $day;
    }

    private function dayNote(int $userId, CarbonInterface $day): ?Note
    {
        return Note::query()->where(['user_id' => $userId, 'is_my_day' => true])->whereDate('date', $day->toDateString())->first();
    }

    private function saveDay(int $userId, CarbonInterface $day, string $content): void
    {
        $note = $this->dayNote($userId, $day);
        if (trim($content) === '') {
            $note?->delete();

            return;
        }
        ($note ?? new Note(['user_id' => $userId, 'is_my_day' => true, 'title' => 'My Day', 'date' => $day]))->fill(['content' => $content])->save();
    }
}
