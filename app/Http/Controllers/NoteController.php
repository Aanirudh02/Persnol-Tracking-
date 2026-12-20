<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\NoteSection;
use App\Models\UserSetting;
use App\Services\AccessService;
use App\Services\AttachmentService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Notes in tabs: My notes (no section), My Day (one page per day), the person's own sections and All.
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
            'normal' => [Note::MINE, $mine()->where('is_my_day', false)->whereNull('note_section_id')->count()],
            'day' => ['My Day', $mine()->where('is_my_day', true)->count()],
        ] + $sections->map(fn (NoteSection $section): array => [$section->name, $section->notes_count])->all() + ['all' => ['All', $mine()->count()]];
        $tab = array_key_exists((string) $request->string('tab'), $tabs) ? (string) $request->string('tab') : 'normal';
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
            ->with('attachments')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('title', "%{$search}%")
                ->orWhereLike('content', "%{$search}%")
                ->orWhereLike('tags', "%{$search}%")))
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
            'sections' => $sections,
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

    public function show(Request $request, Note $note): View
    {
        abort_if($note->user_id !== $request->user()->id, 403);

        return view('notes.show', [
            'note' => $note->load('attachments', 'section'),
            'sections' => $this->sections($request),
            'canEdit' => app(AccessService::class)->allowsHere('notes.edit'),
        ]);
    }

    public function edit(Request $request, Note $note): View|RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        if ($note->is_my_day) {
            return redirect()->route('notes.index', ['tab' => 'day', 'date' => $note->date->toDateString()]);
        }

        return view('notes.form', ['note' => $note->load('attachments'), 'sections' => $this->sections($request)]);
    }

    public function store(Request $request, AttachmentService $attachments): RedirectResponse
    {
        if ($request->input('note_section_id') === 'day') {
            $validated = $request->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'content' => ['required', 'string']], ['date.before_or_equal' => 'My Day is for today or an earlier day.']);
            $day = Carbon::parse($validated['date']);
            $before = $this->dayNote($request->user()->id, $day)?->content;
            $this->saveDay($request->user()->id, $day, ($before === null ? '' : rtrim($before)."\n\n").$validated['content']);

            return redirect()->route('notes.index', ['tab' => 'day', 'date' => $day->toDateString()])->with('success', 'Added to My Day.');
        }

        $validated = $this->validated($request);
        $isFull = $validated['is_pinned'] && $this->pinsAreFull($request);
        $note = Note::create([...$validated, 'is_pinned' => $validated['is_pinned'] && ! $isFull, 'user_id' => $request->user()->id]);
        $attachments->syncFromRequest($request, $note, 'photo', 'notes');

        return redirect()->route('notes.index', ['tab' => $note->tab()])->with('success', $isFull ? 'Saved, but not pinned. '.$this->pinsMessage($request) : 'Note saved.');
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
        if (! $note->is_pinned && $this->pinsAreFull($request)) {
            return back()->with('error', $this->pinsMessage($request));
        }
        $note->update(['is_pinned' => ! $note->is_pinned]);

        return back()->with('success', $note->is_pinned ? 'Note pinned!' : 'Note unpinned.');
    }

    /**
     * To another section, from the page of the note. A page of My Day stays there.
     */
    public function move(Request $request, Note $note): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id || $note->is_my_day, 403);
        $note->update($request->validate(['note_section_id' => $this->sectionRules($request)], ['note_section_id.exists' => 'Pick a section from the list.']));

        return back()->with('success', 'Moved to '.$note->load('section')->sectionName().'.');
    }

    public function update(Request $request, Note $note, AttachmentService $attachments): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id || $note->is_my_day, 403);
        $validated = $this->validated($request);
        $isFull = $validated['is_pinned'] && ! $note->is_pinned && $this->pinsAreFull($request);
        $note->update([...$validated, 'is_pinned' => $validated['is_pinned'] && ! $isFull]);
        $attachments->syncFromRequest($request, $note, 'photo', 'notes');

        return redirect()->route('notes.show', $note)->with('success', $isFull ? 'Saved, but not pinned. '.$this->pinsMessage($request) : 'Note saved.');
    }

    public function destroy(Request $request, Note $note): RedirectResponse
    {
        abort_if($note->user_id !== $request->user()->id, 403);
        $note->delete();

        return redirect()->route('notes.index', ['tab' => $note->tab()])->with('success', 'Note deleted.');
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
            'note_section_id' => ['sometimes', ...$this->sectionRules($request)],
            ...AttachmentService::rules(),
        ], ['note_section_id.exists' => 'Pick a section from the list.', 'images.*.image' => 'Pick a photo.', 'images.*.max' => 'A photo can be 5 MB at most.']);

        return [...Arr::except($validated, ['images', 'remove_attachment_ids']), 'is_pinned' => $request->boolean('is_pinned')];
    }

    /**
     * @return array<int, mixed>
     */
    private function sectionRules(Request $request): array
    {
        return ['present', 'nullable', 'integer', Rule::exists('note_sections', 'id')->where('user_id', $request->user()->id)];
    }

    private function mostPins(Request $request): int
    {
        return UserSetting::getFor($request->user()->id, UserSetting::NOTE_PINS, UserSetting::NOTE_PINS_DEFAULT);
    }

    private function pinsAreFull(Request $request): bool
    {
        return Note::query()->where(['user_id' => $request->user()->id, 'is_pinned' => true])->count() >= $this->mostPins($request);
    }

    private function pinsMessage(Request $request): string
    {
        return 'You already have '.$this->mostPins($request).' pinned. Unpin a note first, or allow more in Settings.';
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
