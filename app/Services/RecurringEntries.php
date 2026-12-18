<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Normal expenses, family expenses and income as one kind of entry, and which recurring item each one
 * belongs to. Order: a link saved on the entry, then its description, then its category.
 *
 * Archived, deleted and voluntary entries, sub-items and entries filed from a credit or debt are left out.
 * The normal copy of a personal expense is in the normal book, as on the Expenses page, unless the personal
 * expense itself belongs to a Family recurring item.
 *
 * @phpstan-type Entry array{id: int, ids: array<int, int>, date: CarbonInterface, description: string, amount: float, category_id: ?int, key: string, note: ?string, mark_id: ?int, copy: bool}
 */
class RecurringEntries
{
    private const MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    /**
     * What makes two descriptions the same item: capital letters, signs, month names and years do not matter.
     */
    public static function keyOf(?string $description): string
    {
        $plain = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower((string) $description)));
        $words = trim((string) preg_replace(['/\b(?:'.self::MONTHS.'|20\d\d)\b/u', '/\s+/u'], [' ', ' '], $plain));

        return mb_substr($words !== '' ? $words : $plain, 0, 255);
    }

    /**
     * A name for an item: the description without its month and year ("Broadband bill, November" → "Broadband bill").
     */
    public static function itemName(string $description): string
    {
        $name = (string) preg_replace(['/[\s,;:(\/-]*\b(?:'.self::MONTHS.'|20\d\d)\b[)\s]*/iu', '/\s+/u'], [' ', ' '], $description);
        $name = trim($name, " \t,;:-/(");

        return $name !== '' ? $name : trim($description);
    }

    /**
     * Moves a month (and year) named in a description to another month: "Rent, November 2026" → "Rent, December 2026".
     */
    public static function withMonthOf(string $description, CarbonInterface $from, CarbonInterface $to): string
    {
        foreach (['F', 'M'] as $format) {
            if (preg_match('/\b'.$from->format($format).'\b/i', $description) === 1) {
                return (string) preg_replace(
                    ['/\b'.$from->format($format).'\b/i', '/\b'.$from->year.'\b/'],
                    [$to->format($format), (string) $to->year],
                    $description
                );
            }
        }

        return $description;
    }

    /**
     * @return class-string<Expense|PersonalExpense|Income>
     */
    public static function modelOf(string $book): string
    {
        return ['normal' => Expense::class, 'personal' => PersonalExpense::class, 'income' => Income::class][$book];
    }

    /**
     * The entries of one book, oldest first: the last months set in config/recurring.php, or all of them.
     *
     * @return Collection<int, Entry>
     */
    public function load(int $userId, string $book, bool $fullHistory = false): Collection
    {
        $since = today()->subMonthsNoOverflow((int) config('recurring.look_back_months'));

        $records = $this->query($userId, $book)
            ->when(! $fullHistory, fn (Builder $query) => $query->where('date', '>=', $since->toDateString()))
            ->when($book === 'normal', fn (Builder $query) => $query->with(['friendSplits', 'friendSplit', 'expenseGroup']))
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $originals = $book === 'normal' ? $this->originalsOf($userId, $records) : collect();
        $inFamily = $originals->isEmpty() ? [] : $this->marksForRecords($userId, 'personal', $originals);
        $records = $records->reject(fn (Expense|PersonalExpense|Income $record): bool => $originals->has($record->id) && isset($inFamily[$originals[$record->id]->id]))->values();

        $entries = $records->toBase()->map(fn (Expense|PersonalExpense|Income $record): array => [...$this->entry($record), 'copy' => $originals->has($record->id)]);

        return $book === 'normal' ? $this->joinPaymentLines($entries, $records->keyBy('id')) : $entries;
    }

    /**
     * @return Builder<Expense>|Builder<PersonalExpense>|Builder<Income>
     */
    public function query(int $userId, string $book): Builder
    {
        return self::modelOf($book)::query()
            ->where('user_id', $userId)
            ->where(fn (Builder $query) => $query->whereNull('credit_debt_id')->orWhereNotNull('recurring_mark_id'))
            ->when($book !== 'income', fn (Builder $query) => $query
                ->where('is_voluntary', false)
                ->where(fn (Builder $query) => $query->whereNull('is_archived')->orWhere('is_archived', false)))
            ->when($book === 'normal', fn (Builder $query) => $query
                ->whereNull('parent_id'));
    }

    /**
     * The personal expenses that the given normal ones are copies of, by the id of the copy.
     *
     * @param  Collection<int, Expense>  $records
     * @return Collection<int, PersonalExpense>
     */
    private function originalsOf(int $userId, Collection $records): Collection
    {
        return PersonalExpense::query()->where('user_id', $userId)->whereNotNull('expense_id')->get()
            ->whereIn('expense_id', $records->pluck('id')->all())
            ->keyBy('expense_id')
            ->toBase();
    }

    /**
     * @return Entry
     */
    public function entry(Expense|PersonalExpense|Income $record): array
    {
        $description = self::nameOf($record);

        return [
            'id' => (int) $record->id,
            'ids' => [(int) $record->id],
            'date' => $record->date,
            'description' => $description,
            // The full bill, not only my share, so a split does not look like a price change
            'amount' => match (true) {
                $record instanceof Expense => $record->originalBillTotal(),
                $record instanceof PersonalExpense => round($record->totalAmount(), 2),
                default => (float) $record->amount,
            },
            'category_id' => $record->category_id === null ? null : (int) $record->category_id,
            'key' => self::keyOf($description),
            'note' => $record instanceof Income ? null : $record->amount_change_note,
            'mark_id' => $record->recurring_mark_id === null ? null : (int) $record->recurring_mark_id,
            'copy' => false,
        ];
    }

    /**
     * An income without a description goes by its source; the normal copy of a personal expense goes by the
     * description of that expense.
     */
    public static function nameOf(Expense|PersonalExpense|Income $record): string
    {
        return match (true) {
            $record instanceof Income => trim((string) ($record->description ?: $record->source)),
            $record instanceof Expense => trim((string) preg_replace('/^\s*\[Personal\]\s*/i', '', (string) $record->description)),
            default => trim((string) $record->description),
        };
    }

    /**
     * The tracked and stopped items of a book, by id.
     *
     * @return Collection<int, RecurringMark>
     */
    public function marks(int $userId, string $book): Collection
    {
        return RecurringMark::query()
            ->where('user_id', $userId)
            ->where('book', $book)
            ->whereIn('status', [RecurringMark::TRACKED, RecurringMark::STOPPED])
            ->with(match ($book) {
                'normal' => ['expenseCategory.parent', 'expenseCategory.mergedInto'],
                'personal' => ['personalCategory.parent', 'personalCategory.mergedInto'],
                default => [],
            })
            ->orderBy('name')
            ->get()
            ->keyBy('id')
            ->toBase();
    }

    /**
     * Sorts entries under their items; the ones that belong to none are under 0.
     *
     * @param  Collection<int, Entry>  $entries
     * @param  Collection<int, RecurringMark>  $marks
     * @return array<int, Collection<int, Entry>>
     */
    public function byMark(Collection $entries, Collection $marks): array
    {
        $markOf = $this->matcher($entries->pluck('category_id')->filter()->unique()->values()->all(), $marks);

        return $entries->groupBy(fn (array $entry): int => $markOf($entry)->id ?? 0)->all();
    }

    /**
     * The item each record of a list belongs to, for its Actions menu.
     *
     * @param  iterable<int, Expense|PersonalExpense|Income>  $records
     * @return array<int, RecurringMark> by record id
     */
    public function marksForRecords(int $userId, string $book, iterable $records): array
    {
        $marks = $this->marks($userId, $book);
        if ($marks->isEmpty()) {
            return [];
        }

        $records = collect($records)->unique('id');
        $markOf = $this->matcher($records->pluck('category_id')->filter()->unique()->values()->all(), $marks);

        return $records
            ->mapWithKeys(fn (Expense|PersonalExpense|Income $record): array => [$record->id => $markOf([
                'mark_id' => $record->recurring_mark_id,
                'key' => self::keyOf(self::nameOf($record)),
                'category_id' => $record->category_id,
            ])])
            ->filter()
            ->all();
    }

    /**
     * The Recurring line of each Actions menu: the history when it is tracked, else the page to track it.
     * Voluntary entries, sub-items and entries filed from a credit or debt have none. The normal copy of a
     * personal expense leads to the personal expense, unless only the copy is tracked.
     *
     * @param  iterable<int, Expense|PersonalExpense|Income>  $records
     * @return array<int, array{url: string, label: string, note: string}> by record id
     */
    public function menuLinks(int $userId, string $book, iterable $records): array
    {
        $records = collect($records)->filter(fn (Expense|PersonalExpense|Income $record): bool => ! $record->is_voluntary
            && $record->parent_id === null
            && ($record->credit_debt_id === null || $record->recurring_mark_id !== null))->unique('id');
        if ($records->isEmpty()) {
            return [];
        }

        $originals = $book === 'normal'
            ? $this->originalsOf($userId, $records)
            : collect();
        if ($originals->isNotEmpty()) {
            $inFamily = $this->marksForRecords($userId, 'personal', $originals);
            $tracked = $this->marksForRecords($userId, 'normal', $records->whereIn('id', $originals->keys()));
            $originals = $originals->reject(fn (PersonalExpense $original, int $copyId): bool => isset($tracked[$copyId]) && ! isset($inFamily[$original->id]));
        }
        $links = [];
        foreach ([[$book, $records->reject(fn ($record): bool => $originals->has($record->id))], ['personal', $originals]] as [$ownBook, $own]) {
            $marks = $own->isEmpty() ? [] : $this->marksForRecords($userId, $ownBook, $own);
            foreach ($own as $key => $record) {
                $mark = $marks[$record->id] ?? null;
                $links[$ownBook === $book ? $record->id : $key] = $mark
                    ? ['url' => route('recurring.show', $mark), 'label' => 'Recurring history', 'note' => $mark->name]
                    : ['url' => route('recurring.create', ['book' => $ownBook, 'entry' => $record->id]), 'label' => 'Recurring', 'note' => 'Daily, weekly, monthly, yearly or your own gap'];
            }
        }

        return $links;
    }

    /**
     * The item a description and category belong to, before anything is saved (the Add form).
     *
     * @param  Collection<int, RecurringMark>  $marks
     */
    public function markFor(Collection $marks, ?string $description, ?int $categoryId): ?RecurringMark
    {
        return $this->matcher(array_filter([$categoryId]), $marks)(['mark_id' => null, 'key' => self::keyOf($description), 'category_id' => $categoryId]);
    }

    /**
     * @param  array<int, int|string>  $categoryIds  categories of the entries to match
     * @param  Collection<int, RecurringMark>  $marks
     * @return callable(array<string, mixed>): ?RecurringMark
     */
    private function matcher(array $categoryIds, Collection $marks): callable
    {
        $byKey = [];
        $byCategory = [];
        foreach ($marks as $mark) {
            foreach ($mark->keys() as $key) {
                $byKey[$key] ??= $mark;
            }
            if ($mark->match === RecurringMark::CATEGORY && ($category = $mark->bookCategory())) {
                $byCategory[$category->id] ??= $mark;
            }
        }

        $parents = $byCategory === [] || $categoryIds === []
            ? collect()
            : ($marks->first()->book === 'personal' ? PersonalExpenseCategory::class : ExpenseCategory::class)::query()->whereKey($categoryIds)->pluck('parent_id', 'id');

        return fn (array $entry): ?RecurringMark => $marks->get((int) $entry['mark_id'])
            ?? ($entry['key'] === '' ? null : ($byKey[$entry['key']] ?? null))
            ?? $byCategory[(int) $entry['category_id']]
            ?? $byCategory[(int) $parents->get((int) $entry['category_id'])]
            ?? null;
    }

    /**
     * One bill paid with more than one method is saved as a group of rows: here it is one entry again.
     * A group the user made from different expenses stays as it is.
     *
     * @param  Collection<int, Entry>  $entries
     * @param  Collection<int, Expense>  $records  by id
     * @return Collection<int, Entry>
     */
    private function joinPaymentLines(Collection $entries, Collection $records): Collection
    {
        return $entries
            ->groupBy(function (array $entry) use ($records): string {
                $group = $records->get($entry['id'])->expenseGroup;

                return $group !== null && self::keyOf($group->name) === $entry['key']
                    ? 'group-'.$group->id.'-'.$entry['date']->toDateString()
                    : 'entry-'.$entry['id'];
            })
            ->map(fn (Collection $lines): array => [
                ...$lines->first(),
                'ids' => $lines->pluck('id')->all(),
                'amount' => round((float) $lines->sum('amount'), 2),
                'note' => $lines->pluck('note')->filter()->first(),
                'mark_id' => $lines->pluck('mark_id')->filter()->first(),
            ])
            ->values();
    }
}
