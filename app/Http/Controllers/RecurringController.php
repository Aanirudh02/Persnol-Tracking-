<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use App\Services\ComingUpService;
use App\Services\RecurringEntries;
use App\Services\RecurringFinder;
use App\Services\RecurringTiming;
use App\Services\RecurringTracker;
use App\Support\DateFilter;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Recurring (normal), Family recurring and Recurring income, and Coming up. The app suggests, the user
 * decides: only decisions are saved (RecurringTracker), the rest is worked out from the entries.
 *
 * @phpstan-import-type Entry from RecurringEntries
 */
class RecurringController extends Controller
{
    public const TITLES = ['normal' => 'Recurring', 'personal' => 'Family recurring', 'income' => 'Recurring income'];

    public function __construct(
        private RecurringEntries $entries,
        private RecurringFinder $finder,
        private ComingUpService $comingUp,
        private RecurringTracker $tracker,
    ) {}

    public function index(Request $request, string $book = 'normal'): View
    {
        $userId = $request->user()->id;
        $marks = $this->entries->marks($userId, $book);
        $byMark = $this->entries->byMark($this->entries->load($userId, $book), $marks);
        $free = $byMark[0] ?? collect();

        $dates = DateFilter::fromRequest($request);
        $search = trim((string) $request->input('search'));
        $rows = $marks->map(fn (RecurringMark $mark): array => $this->inPeriod($this->row($mark, $byMark[$mark->id] ?? collect()), $dates))
            ->filter(fn (array $row): bool => $this->matches($row, $dates, $search))
            ->values();
        [$stopped, $running] = $rows->partition(fn (array $row): bool => $row['mark']->isStopped());
        [$paused, $tracked] = $running->partition(fn (array $row): bool => $row['mark']->isPaused());
        $same = $this->finder->sameItem($marks, $free);
        $found = $this->foundIn($userId, $book, $free, $same);

        return view('finance.recurring.index', [
            'book' => $book,
            'title' => self::TITLES[$book],
            'groups' => collect(RecurringTiming::GROUPS)
                ->mapWithKeys(fn (string $group): array => [$group => $tracked->filter(fn (array $row): bool => $row['mark']->timing()->group() === $group)->values()])
                ->filter(fn (Collection $group): bool => $group->isNotEmpty()),
            'stopped' => $stopped->values(),
            'paused' => $paused->values(),
            'quiet' => $tracked->where('quiet', true)->values(),
            'timingChanges' => $tracked->whereNotNull('timing_change')->values(),
            'same' => $same,
            'found' => $found,
            'categoryLabels' => $this->categoriesOf($book, $found->pluck('last'))->pluck('label', 'id'),
            'thisMonth' => round((float) $tracked->sum('month_total'), 2),
            'lastMonth' => round((float) $tracked->sum('last_month_total'), 2),
            'dates' => $dates,
            'search' => $search,
            'isFiltered' => $dates->period !== 'all' || $search !== '',
            'inPeriod' => round((float) $rows->sum('period_total'), 2),
        ]);
    }

    /**
     * The row with what was paid in the chosen period: period_times and period_total.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function inPeriod(array $row, DateFilter $dates): array
    {
        $paid = $row['entries']->filter(fn (array $entry): bool => ($dates->from === null || $entry['date']->toDateString() >= $dates->from)
            && ($dates->to === null || $entry['date']->toDateString() <= $dates->to));

        return [...$row, 'period_times' => $paid->count(), 'period_total' => round((float) $paid->sum('amount'), 2)];
    }

    /**
     * Whether an item was paid in the chosen period and its name or category has the search words.
     *
     * @param  array<string, mixed>  $row
     */
    private function matches(array $row, DateFilter $dates, string $search): bool
    {
        if (($dates->from !== null || $dates->to !== null) && $row['period_times'] === 0) {
            return false;
        }

        return $search === '' || Str::contains($row['mark']->name.' '.$row['category'], $search, ignoreCase: true);
    }

    /**
     * The entries of one suggestion with a graph, and what else is in its category: ?entry=id of one of its
     * entries, or ?category=id when a whole category is suggested.
     */
    public function history(Request $request, string $book): View|RedirectResponse
    {
        $userId = $request->user()->id;
        $marks = $this->entries->marks($userId, $book);
        $free = $this->entries->byMark($this->entries->load($userId, $book), $marks)[0] ?? collect();
        $categoryId = $request->integer('category');
        $entryId = $request->integer('entry');
        $item = $this->foundIn($userId, $book, $free, $this->finder->sameItem($marks, $free))
            ->first(fn (array $item): bool => $categoryId > 0
                ? $item['category_id'] === $categoryId
                : $item['category_id'] === null && $item['entries']->contains('id', $entryId));

        if ($item === null) {
            // Tracked or refused meanwhile: go on, with the message of that
            $request->session()->reflash();
            $record = $entryId > 0 ? $this->entries->query($userId, $book)->find($entryId) : null;
            $mark = $record ? ($this->entries->marksForRecords($userId, $book, [$record])[$record->id] ?? null) : null;

            return $mark !== null ? redirect()->route('recurring.show', $mark) : redirect()->route('recurring.index', $book);
        }

        $entries = $item['entries'];
        $isCounted = $item['guess']['timing']->isCounted();
        $thisMonth = $entries->filter(fn (array $entry): bool => $entry['date']->isSameMonth(today()));
        $usualCategory = $entries->countBy('category_id')->sortDesc()->keys()->first();
        $usualCategory = $usualCategory ? (int) $usualCategory : null;
        $others = $usualCategory === null ? collect() : $free->where('category_id', $usualCategory)->whereNotIn('id', $entries->pluck('id')->all())->reverse()->values();
        $rows = $entries->map(fn (array $entry, int $index): array => ['entry' => $entry, 'before' => $index > 0 ? $entries[$index - 1] : null]);
        [$rows, $sort] = $this->sorted($rows, $request);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('finance.recurring.history', [
            'book' => $book,
            'title' => self::TITLES[$book],
            'item' => $item,
            'isCounted' => $isCounted,
            'points' => $this->points($entries, $isCounted),
            'thisMonth' => ['total' => round((float) $thisMonth->sum('amount'), 2), 'times' => $thisMonth->count()],
            'average' => round((float) $entries->avg('amount'), 2),
            'usualCategory' => $usualCategory,
            'categories' => $categories = $this->categoriesOf($book, $entries),
            'categoryLabels' => $categories->pluck('label', 'id'),
            'others' => $others,
            'sort' => $sort,
            'rows' => (new LengthAwarePaginator($rows->forPage($page, 20)->values(), $rows->count(), 20, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }

    public function comingUp(Request $request): View
    {
        $userId = $request->user()->id;

        return view('finance.recurring.coming_up', [
            ...$this->comingUp->list($userId),
            'categories' => ExpenseCategory::query()->selectableFor($userId)->get(),
            'personalCategories' => PersonalExpenseCategory::query()->selectableFor($userId)->get(),
        ]);
    }

    /**
     * Add by hand, from a row of a list (?entry=id), or from a suggestion that is changed first (&keys[]=...,
     * or ?category=id when a whole category repeats).
     */
    public function create(Request $request, string $book): View|RedirectResponse
    {
        $userId = $request->user()->id;
        $all = $this->entries->load($userId, $book);
        $entry = null;
        $keys = array_values(array_filter((array) $request->query('keys', []), is_string(...)));

        if ($request->filled('entry')) {
            $record = $this->entries->query($userId, $book)->findOrFail($request->integer('entry'));
            $mark = $this->entries->marksForRecords($userId, $book, [$record])[$record->id] ?? null;
            if ($mark !== null) {
                return redirect()->route('recurring.show', $mark);
            }
            $entry = $this->entries->entry($record);
            $keys = $keys ?: [$entry['key']];
        }

        $categoryId = $entry === null && $book !== 'income' && $request->filled('category')
            ? $this->categoryClass($book)::query()->selectableFor($userId)->findOrFail($request->integer('category'))->id
            : null;

        $matching = match (true) {
            $entry !== null => $all->whereIn('key', array_filter($keys))->values(),
            $categoryId !== null => $all->where('category_id', $categoryId)->values(),
            default => collect(),
        };
        $guess = $this->finder->guess($matching);
        // The timing picked in the "Found by the app" row comes along to the form
        $asked = $request->query('timing');
        $picked = RecurringTiming::parse(is_string($asked) ? $asked : null);
        $timing = $picked->isFixed() || $asked === RecurringTiming::ANY ? $picked : ($guess['timing'] ?? RecurringTiming::parse('1 month'));

        return view('finance.recurring.form', [
            ...$this->formOptions($userId, $book, $all),
            'book' => $book,
            'mark' => null,
            'entry' => $entry,
            'keys' => $keys,
            'guess' => $guess,
            'values' => [
                'match' => $categoryId !== null || ($entry && $entry['key'] === '') ? RecurringMark::CATEGORY : RecurringMark::ITEM,
                'name' => $entry ? RecurringEntries::itemName($entry['description']) : '',
                'category_id' => $categoryId ?? $entry['category_id'] ?? null,
                'timing' => $timing->value(),
                'usual_amount' => $matching->last()['amount'] ?? $entry['amount'] ?? null,
                'next_date' => null,
            ],
        ]);
    }

    /**
     * Saves one item, or one for each ticked subcategory of a category with different bills under it.
     */
    public function store(Request $request, string $book): RedirectResponse
    {
        $userId = $request->user()->id;
        $validated = $this->validateItem($request, $book);
        $items = [$validated];

        if ($validated['match'] === RecurringMark::CATEGORY && $request->boolean('by_subcategory')) {
            $names = $this->categoryClass($book)::query()->selectableFor($userId)->pluck('name', 'id');
            $items = collect($validated['subs'] ?? [])
                ->filter(fn (array $sub, int|string $id): bool => ! empty($sub['on']) && $names->has((int) $id))
                ->map(fn (array $sub, int|string $id): array => [...$sub, 'match' => RecurringMark::CATEGORY, 'category_id' => (int) $id, 'name' => $names[(int) $id]])
                ->values()
                ->all();
            if ($items === []) {
                throw ValidationException::withMessages(['subs' => 'Tick at least one.']);
            }
        } elseif ($validated['match'] === RecurringMark::CATEGORY) {
            $items[0]['name'] = $this->categoryClass($book)::query()->selectableFor($userId)->findOrFail($validated['category_id'])->name;
        }

        foreach ($items as $item) {
            $this->assertNotTracked($userId, $book, $item);
        }
        foreach ($items as $item) {
            $this->tracker->save(new RecurringMark(['user_id' => $userId, 'book' => $book]), $item);
        }

        $names = implode(', ', array_column($items, 'name'));

        return redirect()->route('recurring.index', $book)->with('success', $names.(count($items) === 1 ? ' is' : ' are').' now tracked.');
    }

    /**
     * "Not recurring" on a suggestion.
     */
    public function refuse(Request $request, string $book): RedirectResponse
    {
        $userId = $request->user()->id;
        if ($book !== 'income' && $request->input('match') === RecurringMark::CATEGORY) {
            $category = $this->categoryClass($book)::query()->selectableFor($userId)->findOrFail($request->integer('category_id'));
            $this->tracker->refuseCategory($userId, $book, $category->id, $category->name);

            return back()->with('success', 'The app will not suggest '.$category->name.' again. You can still add it by hand.');
        }

        $validated = $request->validate(['name' => ['required', 'string', 'max:255'], 'keys' => ['required', 'array'], 'keys.*' => ['string', 'max:255']]);
        $this->tracker->refuse($userId, $book, $validated['name'], $validated['keys']);

        return back()->with('success', 'The app will not suggest '.$validated['name'].' again. You can still add it by hand.');
    }

    public function show(Request $request, RecurringMark $mark): View
    {
        $this->authorizeMark($request, $mark);

        $entries = $this->tracker->entriesOf($mark);
        $isCounted = $mark->timing()->isCounted();
        $rows = $entries->map(fn (array $entry, int $index): array => [
            'entry' => $entry,
            'before' => $index > 0 ? $entries[$index - 1]['amount'] : null,
            // Held only by its link: its description was changed to another one
            'can_take_out' => $mark->match === RecurringMark::ITEM && $entry['mark_id'] !== null && ! in_array($entry['key'], $mark->keys(), true),
        ]);
        [$rows, $sort] = $this->sorted($rows, $request);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('finance.recurring.show', [
            'mark' => $mark,
            'title' => self::TITLES[$mark->book],
            'row' => $this->row($mark, $entries),
            'points' => $this->points($entries, $isCounted),
            'average' => $entries->isEmpty() ? null : round((float) $entries->avg('amount'), 2),
            'first' => $entries->first(),
            'isCounted' => $isCounted,
            'sort' => $sort,
            'rows' => (new LengthAwarePaginator($rows->forPage($page, 20)->values(), $rows->count(), 20, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }

    public function edit(Request $request, RecurringMark $mark): View
    {
        $this->authorizeMark($request, $mark);
        $entries = $this->tracker->entriesOf($mark);

        return view('finance.recurring.form', [
            ...$this->formOptions($mark->user_id, $mark->book, collect()),
            'book' => $mark->book,
            'mark' => $mark,
            'entry' => null,
            'keys' => [],
            'guess' => null,
            'values' => [
                'match' => $mark->match,
                'name' => $mark->name,
                'category_id' => $mark->bookCategory()?->id,
                'timing' => $mark->timing()->value(),
                'usual_amount' => $mark->usual_amount,
                'next_date' => $this->comingUp->nextDate($mark, $entries)?->toDateString(),
            ],
        ]);
    }

    public function update(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $validated = $this->validateItem($request, $mark->book, $mark);
        if ($validated['match'] === RecurringMark::CATEGORY && blank($validated['name'] ?? null)) {
            $validated['name'] = $this->categoryClass($mark->book)::query()->findOrFail($validated['category_id'])->name;
        }
        $this->assertNotTracked($mark->user_id, $mark->book, $validated, $mark);
        $this->tracker->save($mark, $validated);

        return redirect()->route('recurring.index', $mark->book)->with('success', $mark->name.' saved.');
    }

    public function timing(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $validated = $request->validate(['timing' => ['required', 'string', $this->timingRule()], 'keep' => ['nullable', 'boolean']]);

        if ($request->boolean('keep')) {
            $this->tracker->refuseTiming($mark, $validated['timing']);

            return back()->with('success', $mark->name.' stays '.lcfirst($mark->timing()->label()).'.');
        }

        $this->tracker->changeTiming($mark, $validated['timing']);

        return back()->with('success', $mark->name.' moved to '.$mark->timing()->group().'.');
    }

    public function stop(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $validated = $request->validate(['stopped_on' => ['required', 'date'], 'stop_reason' => ['nullable', 'string', 'max:255']]);
        $this->tracker->stop($mark, $validated['stopped_on'], $validated['stop_reason'] ?? null);

        return back()->with('success', $mark->name.' is now under Stopped. Its entries stay.');
    }

    public function running(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $this->tracker->stillRunning($mark);

        return back()->with('success', 'Okay. The app will ask again later if nothing comes.');
    }

    public function pause(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        abort_if($mark->isStopped(), 404);
        $validated = $request->validate(['paused_until' => ['nullable', 'date', 'after:today']], ['paused_until.after' => 'Pick a day after today, or leave it empty.']);
        $this->tracker->pause($mark, $validated['paused_until'] ?? null);

        return back()->with('success', $mark->name.' is paused'.($mark->paused_until ? ' until '.$mark->paused_until->format('d M Y') : '').'.');
    }

    public function resume(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $this->tracker->resume($mark);

        return back()->with('success', $mark->name.' is running again.');
    }

    public function skip(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $skipped = $this->tracker->skipNext($mark);

        return back()->with($skipped ? 'success' : 'error', $skipped ? $mark->name.' is skipped on '.$skipped->format('d M Y').'.' : 'There is no next date to skip.');
    }

    public function undoSkip(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $this->tracker->undoSkip($mark);

        return back()->with('success', $mark->name.' is not skipped any more.');
    }

    public function startAgain(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $validated = $request->validate(['next_date' => [$mark->timing()->isCounted() ? 'nullable' : 'required', 'date']]);
        $this->tracker->startAgain($mark, $validated['next_date'] ?? null);

        return back()->with('success', $mark->name.' is running again.');
    }

    public function same(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $validated = $request->validate(['key' => ['required', 'string', 'max:255'], 'same' => ['required', 'boolean']]);
        $isSame = $request->boolean('same');
        $this->tracker->answerSameItem($mark, $validated['key'], $isSame);

        return back()->with('success', $isSame ? 'Added to '.$mark->name.'.' : 'Kept apart from '.$mark->name.'. The app will not ask again.');
    }

    public function destroy(Request $request, RecurringMark $mark): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $name = $mark->name;
        $book = $mark->book;
        $this->tracker->delete($mark);

        return redirect()->route('recurring.index', $book)->with('success', $name.' is not tracked any more. Its entries stay.');
    }

    public function takeOut(Request $request, RecurringMark $mark, int $entry): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        $this->tracker->takeOut($mark, $entry);

        return back()->with('success', 'Taken out of '.$mark->name.'.');
    }

    /**
     * Why the amount changed this time.
     */
    public function reason(Request $request, RecurringMark $mark, int $entry): RedirectResponse
    {
        $this->authorizeMark($request, $mark);
        abort_if($mark->book === 'income', 404);
        $validated = $request->validate(['amount_change_note' => ['nullable', 'string', 'max:255']]);
        $this->entries->query($mark->user_id, $mark->book)->findOrFail($entry)->update(['amount_change_note' => $validated['amount_change_note'] ?? null]);

        return back()->with('success', 'Reason saved.');
    }

    /**
     * For the Add forms: the last amount of the item a description or category belongs to.
     */
    public function hint(Request $request, string $book): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date'],
            'except' => ['nullable', 'integer'],
        ]);
        $userId = $request->user()->id;
        $marks = $this->entries->marks($userId, $book)->where('status', RecurringMark::TRACKED);
        $mark = $marks->isEmpty() ? null : $this->entries->markFor($marks, $validated['description'] ?? null, isset($validated['category_id']) ? (int) $validated['category_id'] : null);
        if ($mark === null) {
            return response()->json(['name' => null]);
        }

        $date = isset($validated['date']) ? today()->parse($validated['date']) : today();
        $entries = ($this->entries->byMark($this->entries->load($userId, $book), $this->entries->marks($userId, $book))[$mark->id] ?? collect())
            ->reject(fn (array $entry): bool => in_array((int) ($validated['except'] ?? 0), $entry['ids'], true));
        $last = $entries->filter(fn (array $entry): bool => $entry['date']->lte($date))->last();
        $month = $entries->filter(fn (array $entry): bool => $entry['date']->isSameMonth($date));

        return response()->json([
            'name' => $mark->name,
            'counted' => $mark->timing()->isCounted(),
            'last' => $last ? ['amount' => $last['amount'], 'date' => $last['date']->format('d M Y')] : null,
            'times' => $month->count(),
            'total' => round((float) $month->sum('amount'), 2),
            'month' => $date->format('F'),
        ]);
    }

    /**
     * One line of a Recurring page.
     *
     * @param  Collection<int, Entry>  $entries  oldest first
     * @return array<string, mixed>
     */
    private function row(RecurringMark $mark, Collection $entries): array
    {
        $from = today()->startOfMonth();
        $lastMonth = $from->copy()->subMonthsNoOverflow(1);
        $sameDay = $lastMonth->copy()->setDay(min(today()->day, $lastMonth->daysInMonth));
        $between = fn (CarbonInterface $start, CarbonInterface $end): Collection => $entries->filter(fn (array $entry): bool => $entry['date']->betweenIncluded($start, $end));
        $now = $between($from, today()->endOfMonth());
        $before = $between($lastMonth, $sameDay);

        return [
            'mark' => $mark,
            'entries' => $entries,
            'category' => $mark->bookCategory()?->label,
            'last' => $entries->last(),
            'previous' => $entries->count() > 1 ? $entries[$entries->count() - 2] : null,
            'trend' => $entries->take(-(int) config('recurring.trend_points'))->values(),
            'times' => $entries->count(),
            'first' => $entries->first(),
            'total' => round((float) $entries->sum('amount'), 2),
            'next' => $this->comingUp->nextDate($mark, $entries),
            'quiet' => $this->comingUp->isQuiet($mark, $entries),
            'timing_change' => $mark->isStopped() || $mark->isPaused() ? null : $this->finder->timingChange($mark, $entries),
            'month_times' => $now->count(),
            'month_total' => round((float) $now->sum('amount'), 2),
            'last_month_times' => $before->count(),
            'last_month_total' => round((float) $before->sum('amount'), 2),
        ];
    }

    /**
     * The categories of a book, and for each one what its entries say about timing and amount.
     *
     * @param  Collection<int, Entry>  $entries
     * @return array{categories: Collection<int, ExpenseCategory|PersonalExpenseCategory>, categoryFacts: Collection<int, array<string, mixed>>}
     */
    private function formOptions(int $userId, string $book, Collection $entries): array
    {
        if ($book === 'income') {
            return ['categories' => collect(), 'categoryFacts' => collect()];
        }

        $categories = $this->categoryClass($book)::query()->selectableFor($userId)->get();
        $byCategory = $entries->groupBy('category_id');
        $tracked = $this->entries->marks($userId, $book)->where('match', RecurringMark::CATEGORY)->map(fn (RecurringMark $mark): ?int => $mark->bookCategory()?->id)->filter()->flip();

        return [
            'categories' => $categories,
            'categoryFacts' => $categories->toBase()->map(function (ExpenseCategory|PersonalExpenseCategory $category) use ($byCategory, $tracked): array {
                $own = $byCategory->get($category->id, collect());

                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'parent' => $category->parent_id,
                    'tracked' => $tracked->has($category->id),
                    'times' => $own->count(),
                    'amount' => $own->last()['amount'] ?? null,
                    'last' => isset($own->last()['date']) ? $own->last()['date']->format('d M Y') : null,
                    'timing' => ($this->finder->guess($own)['timing'] ?? null)?->value(),
                ];
            })->values(),
        ];
    }

    /**
     * @return class-string<ExpenseCategory|PersonalExpenseCategory>
     */
    private function categoryClass(string $book): string
    {
        return $book === 'personal' ? PersonalExpenseCategory::class : ExpenseCategory::class;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request, string $book, ?RecurringMark $mark = null): array
    {
        $isCategory = $book !== 'income' && $request->input('match') === RecurringMark::CATEGORY;
        $bySubcategory = $isCategory && $mark === null && $request->boolean('by_subcategory');
        $table = $book === 'personal' ? 'personal_expense_categories' : 'expense_categories';
        $userId = $request->user()->id;

        $validated = $request->validate([
            'match' => ['nullable', Rule::in([RecurringMark::ITEM, RecurringMark::CATEGORY])],
            'name' => [$isCategory ? 'nullable' : 'required', 'string', 'max:255'],
            'category_id' => [
                $isCategory ? 'required' : 'nullable', 'integer',
                Rule::exists($table, 'id')->where(fn ($query) => $query->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId))),
            ],
            'timing' => [$bySubcategory ? 'nullable' : 'required', 'string', $this->timingRule()],
            'usual_amount' => ['nullable', 'numeric', 'min:0'],
            'next_date' => ['nullable', 'date'],
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string', 'max:255'],
            'subs' => ['nullable', 'array'],
            'subs.*.on' => ['nullable', 'boolean'],
            'subs.*.timing' => ['nullable', 'string', $this->timingRule()],
            'subs.*.usual_amount' => ['nullable', 'numeric', 'min:0'],
            'subs.*.next_date' => ['nullable', 'date'],
        ], [
            'name.required' => 'Enter a name.',
            'category_id.required' => 'Pick a category.',
            'usual_amount.min' => 'The amount cannot be below 0.',
            'subs.*.usual_amount.min' => 'The amount cannot be below 0.',
        ]);

        $validated['match'] = $isCategory ? RecurringMark::CATEGORY : RecurringMark::ITEM;
        if (! $isCategory && RecurringEntries::keyOf($validated['name']) === '') {
            throw ValidationException::withMessages(['name' => 'Enter a name with letters or numbers.']);
        }
        foreach ($validated['subs'] ?? [] as $id => $sub) {
            $validated['subs'][$id]['timing'] = $sub['timing'] ?? '1 month';
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function assertNotTracked(int $userId, string $book, array $item, ?RecurringMark $except = null): void
    {
        $others = $this->entries->marks($userId, $book)->where('id', '!=', $except?->id);

        if ($item['match'] === RecurringMark::CATEGORY) {
            if ($others->contains(fn (RecurringMark $mark): bool => $mark->match === RecurringMark::CATEGORY && $mark->bookCategory()?->id === (int) $item['category_id'])) {
                throw ValidationException::withMessages(['category_id' => $item['name'].' is already tracked. Look in the list or under Stopped.']);
            }

            return;
        }

        $keys = [RecurringEntries::keyOf($item['name']), ...array_map(RecurringEntries::keyOf(...), $item['keys'] ?? [])];
        if ($others->contains(fn (RecurringMark $mark): bool => array_intersect($mark->keys(), $keys) !== [])) {
            throw ValidationException::withMessages(['name' => 'Another recurring item has this name. Look in the list or under Stopped.']);
        }
    }

    private function timingRule(): callable
    {
        return function (string $attribute, mixed $value, callable $fail): void {
            if ($value !== RecurringTiming::ANY && ! RecurringTiming::parse((string) $value)->isFixed()) {
                $fail('Choose how often it repeats.');
            }
        };
    }

    private function authorizeMark(Request $request, RecurringMark $mark): void
    {
        abort_if($mark->user_id !== $request->user()->id, 403);
        abort_if($mark->status === RecurringMark::REFUSED, 404);
    }

    /**
     * What the app found among the entries that belong to no item. A question about the same description comes
     * first; it is not suggested as a new item as well.
     *
     * @param  Collection<int, array<string, mixed>>  $free
     * @param  Collection<int, array<string, mixed>>  $same
     * @return Collection<int, array<string, mixed>>
     */
    private function foundIn(int $userId, string $book, Collection $free, Collection $same): Collection
    {
        return $this->finder->found($userId, $book, $free->whereNotIn('key', $same->pluck('key')->all())->values());
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return Collection<int, ExpenseCategory|PersonalExpenseCategory> by id
     */
    private function categoriesOf(string $book, Collection $entries): Collection
    {
        return $book === 'income' ? collect() : $this->categoryClass($book)::query()->with('parent')
            ->whereKey($entries->pluck('category_id')->filter()->unique()->values()->all())->get()->toBase()->keyBy('id');
    }

    /**
     * Lines of a history by date or amount (?sort=amount&dir=asc); the newest first when nothing is picked.
     *
     * @param  Collection<int, array<string, mixed>>  $rows  oldest first
     * @return array{0: Collection<int, array<string, mixed>>, 1: array{by: string, dir: string}}
     */
    private function sorted(Collection $rows, Request $request): array
    {
        $by = $request->query('sort') === 'amount' ? 'amount' : 'date';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        // The same amounts stay newest first
        $rows = $by === 'amount' ? $rows->reverse()->sortBy(fn (array $row): float => $row['entry']['amount'], descending: $dir === 'desc') : ($dir === 'desc' ? $rows->reverse() : $rows);

        return [$rows->values(), compact('by', 'dir')];
    }

    /**
     * The last 24 points of the graph: each month for daily things, else each entry.
     *
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return Collection<int, array{label: string, short: string, amount: float, times: ?int}>
     */
    private function points(Collection $entries, bool $isCounted): Collection
    {
        return ($isCounted
            ? $entries->groupBy(fn (array $entry): string => $entry['date']->format('Y-m'))->map(fn (Collection $month, string $key): array => [
                'label' => $month->first()['date']->format('M Y').($key === today()->format('Y-m') ? ' so far' : ''),
                'short' => $month->first()['date']->format('M y'),
                'amount' => round((float) $month->sum('amount'), 2),
                'times' => $month->count(),
            ])->values()
            : $entries->map(fn (array $entry): array => [
                'label' => $entry['date']->format('d M Y'),
                'short' => $entry['date']->format('d M'),
                'amount' => $entry['amount'],
                'times' => null,
            ]))->take(-24)->values();
    }
}
