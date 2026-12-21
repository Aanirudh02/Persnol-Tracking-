<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use App\Models\RecurringMark;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers of the Finance Hub for one tab (all, personal, normal) and month.
 *
 * Normal is the same total as the Expenses page, so it includes the normal copies of personal expenses.
 * All counts such an expense once, as the personal one. Voluntary and archived entries are left out.
 *
 * @phpstan-type HubRow array{date: CarbonInterface, name: string, amount: float, category: string, color: ?string, method: string, by: ?string, payers: array<int, array{by: string, amount: float}>, book: string, approx: bool, url: string}
 */
class FinanceHubService
{
    public const VIEWS = ['all' => 'All', 'personal' => 'Personal expenses', 'normal' => 'Normal expenses'];

    public function __construct(
        private FinanceService $finance,
        private ComingUpService $comingUp,
        private RecurringEntries $entries,
        private RecurringFinder $finder,
        private ApproximateExpenseService $approximates,
        private SpendingLimitService $limits,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function month(int $userId, string $view, CarbonInterface $month): array
    {
        $from = $month->copy()->startOfMonth();
        $isCurrent = $from->isSameMonth(today());
        $before = $from->copy()->subMonthsNoOverflow(1);
        // A running month is compared with the same days of the month before
        $beforeEnd = $isCurrent ? $before->copy()->setDay(min(today()->day, $before->daysInMonth)) : $before->copy()->endOfMonth();

        [$rows, $copied] = $this->rows($userId, $view, $from, $from->copy()->endOfMonth());
        [$beforeRows] = $this->rows($userId, $view, $before, $beforeEnd);
        $soFar = $isCurrent ? $rows->filter(fn (array $row): bool => $row['date']->lte(today())) : $rows;
        $week = $isCurrent ? $this->rows($userId, $view, today()->startOfWeek(), today()->endOfWeek())[0] : null;

        return [
            'total' => $this->sum($rows),
            'back' => round((float) $rows->sum('back'), 2),
            'soFar' => $this->sum($soFar),
            'before' => $this->sum($beforeRows),
            'beforeLabel' => $isCurrent ? 'same days of '.$before->format('F') : $before->format('F'),
            'byBook' => $rows->groupBy('book')->map($this->sum(...)),
            'copied' => $copied,
            'categories' => $this->compare($soFar, $beforeRows, 'category'),
            'methods' => $this->compare($soFar, $beforeRows, 'method'),
            'people' => $this->compare($this->byPayer($soFar), $this->byPayer($beforeRows), 'by'),
            'biggest' => $rows->sortByDesc('amount')->take(5)->values(),
            // In the running month the latest of any month, or the list would be empty on the first day
            'recent' => ($isCurrent ? $this->rows($userId, $view, null, null, 10)[0] : $rows)->sortByDesc(fn (array $row): string => $row['date']->toDateString())->take(5)->values(),
            'week' => $week ? $this->sum($week) : null,
            'weekBack' => round((float) $week?->sum('back'), 2),
        ];
    }

    /**
     * The entries behind the totals of a view, for a few days.
     *
     * @return Collection<int, HubRow>
     */
    public function entries(int $userId, string $view, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $this->rows($userId, $view, $from, $to)[0];
    }

    /**
     * The next items of Coming up for this tab, and what the user's balance is after the ones they pay
     * or receive. Family items are listed but not taken from the balance.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, more: int, after: float, late: Collection<int, array<string, mixed>>, quiet: Collection<int, RecurringMark>}
     */
    public function next(int $userId, string $view, float $balance): array
    {
        $list = $this->comingUp->list($userId);
        $isShown = fn (string $book): bool => $view === 'all' || ($view === 'personal') === ($book === 'personal');
        $rows = $list['rows']->filter(fn (array $row): bool => $isShown($row['book']))->values();
        $mine = $rows->where('book', '!=', 'personal');

        return [
            'rows' => $rows->take(5),
            'more' => max(0, $rows->count() - 5),
            'after' => round($balance + (float) $mine->where('incoming', true)->sum('amount') - (float) $mine->where('incoming', false)->sum('amount'), 2),
            'late' => $rows->filter(fn (array $row): bool => $row['date']->lt(today()))->values(),
            'quiet' => $list['quiet']->filter(fn (RecurringMark $mark): bool => $isShown($mark->book))->values(),
        ];
    }

    /**
     * Things to look at, each with a link. An empty list means nothing is waiting.
     *
     * @param  array{late: Collection<int, array<string, mixed>>, quiet: Collection<int, RecurringMark>}  $next
     * @return array<int, array{text: string, detail: string, url: string}>
     */
    public function attention(int $userId, string $view, array $next, float $owedToMe, float $iOwe): array
    {
        $items = [];
        $add = function (string $text, string $detail, string $url) use (&$items): void {
            $items[] = ['text' => $text, 'detail' => $detail, 'url' => $url];
        };
        $names = fn (Collection $list): string => $list->take(3)->implode(', ').($list->count() > 3 ? ' and '.($list->count() - 3).' more' : '');

        foreach (array_keys(SpendingLimitService::BOOKS) as $book) {
            foreach ($view === 'all' || $view === $book ? $this->limits->status($userId, [], $book) : [] as $limit) {
                if ($limit['percent'] >= SpendingLimitService::WARN_AT) {
                    $add(
                        match (true) {
                            $limit['left'] < 0 => '₹'.number_format(-$limit['left'], 2).' over your '.($book === 'personal' ? 'personal ' : '').'limit '.$limit['label'],
                            $limit['left'] == 0 => 'Your '.($book === 'personal' ? 'personal ' : '').'limit '.$limit['label'].' is reached',
                            default => '₹'.number_format($limit['left'], 2).' left of your '.($book === 'personal' ? 'personal ' : '').'limit '.$limit['label'],
                        },
                        '₹'.number_format($limit['spent'], 2).' of ₹'.number_format($limit['limit'], 2)." in {$book} expenses",
                        route($book === 'personal' ? 'personal-expenses.index' : 'expenses.index'),
                    );
                }
            }
            foreach ($view === 'all' || $view === $book ? $this->limits->categoryStatus($userId, $book) : [] as $limit) {
                if ($limit['percent'] >= SpendingLimitService::WARN_AT) {
                    $add(
                        $limit['label'].': '.match (true) {
                            $limit['left'] < 0 => '₹'.number_format(-$limit['left'], 2).' over the limit '.$limit['when'],
                            $limit['left'] == 0 => 'the limit '.$limit['when'].' is reached',
                            default => '₹'.number_format($limit['left'], 2).' left '.$limit['when'],
                        },
                        '₹'.number_format($limit['spent'], 2).' of ₹'.number_format($limit['limit'], 2)." in {$book} expenses",
                        route($book === 'personal' ? 'personal-expenses.index' : 'expenses.index', ['category_id' => $limit['category_id']]),
                    );
                }
            }
        }
        if ($next['late']->isNotEmpty()) {
            $add($next['late']->count().' late in Coming up', $names($next['late']->pluck('name')->unique()->values()), route('coming-up.index'));
        }
        foreach ($next['quiet']->groupBy('book') as $book => $marks) {
            $add($marks->count() === 1 ? 'Still running?' : $marks->count().' items: still running?', $names($marks->pluck('name')), route('recurring.index', $book));
        }
        $approximate = $this->approximates->waiting($userId)->filter(fn (Expense|PersonalExpense $expense): bool => $view === 'all' || $view === ApproximateExpenseService::bookOf($expense));
        if ($approximate->isNotEmpty()) {
            $add($approximate->count().' approximate '.($approximate->count() === 1 ? 'amount' : 'amounts').', about ₹'.number_format($approximate->sum->totalAmount(), 2), $names($approximate->map(fn (Expense|PersonalExpense $expense): string => $expense->description ?: 'Expense')->values()), route('approximations.index'));
        }
        foreach ($view === 'all' ? RecurringMark::BOOKS : ($view === 'personal' ? ['personal'] : ['normal', 'income']) as $book) {
            $free = $this->entries->byMark($this->entries->load($userId, $book), $this->entries->marks($userId, $book))[0] ?? collect();
            $found = $this->finder->found($userId, $book, $free);
            if ($found->isNotEmpty()) {
                $add($found->count().' repeating '.($book === 'income' ? 'income' : ($book === 'personal' ? 'family' : 'normal')).' '.($found->count() === 1 ? 'item' : 'items').' found', $names($found->pluck('name')), route('recurring.index', $book));
            }
        }

        $waiting = ($view === 'personal' ? collect() : Expense::query()->where('user_id', $userId)->expectingPayBack()->with('moneyBacks')->get()->toBase())
            ->concat($view === 'normal' ? [] : PersonalExpense::query()->where('user_id', $userId)->expectingPayBack()->with('moneyBacks')->get())
            ->sum(fn (Expense|PersonalExpense $expense): float => max(0, $expense->payBackStillDue()));
        if ($waiting > 0) {
            $add('₹'.number_format($waiting, 2).' waiting to be paid back', 'Expenses someone will pay back', route('money-back.waiting'));
        }
        if ($view !== 'personal') {
            $open = CreditDebt::query()->where('user_id', $userId)->where('type', 'credit')->with('payments')->get()->filter(fn (CreditDebt $item): bool => $item->remaining() > 0);
            if ($open->isNotEmpty()) {
                $add('₹'.number_format($open->sum(fn (CreditDebt $item): float => $item->remaining()), 2).' in unpaid credits', $open->count().' open '.($open->count() === 1 ? 'credit' : 'credits'), route('credits.index', ['type' => 'credit']));
            }
            if ($owedToMe > 0) {
                $add('Friends owe you ₹'.number_format($owedToMe, 2), $iOwe > 0 ? 'You owe ₹'.number_format($iOwe, 2) : 'You owe nothing', route('friends.index'));
            }
        }

        return $items;
    }

    /**
     * @return array{0: Collection<int, HubRow>, 1: float} the rows, and how much of Normal is a copy of a personal expense
     */
    private function rows(int $userId, string $view, ?CarbonInterface $from, ?CarbonInterface $to, ?int $latest = null): array
    {
        $normal = $view === 'personal' ? collect() : $this->finance->expenseBaseQuery($userId, $from?->toDateString(), $to?->toDateString())
            ->select('expenses.*')
            ->with(['category.parent', 'moneyBacks'])
            ->orderByDesc('expenses.date')
            ->orderByDesc('expenses.id')
            ->when($latest, fn (Builder $query) => $query->limit($latest))
            ->get()
            ->toBase();
        $copyIds = $normal->isEmpty() ? collect() : PersonalExpense::query()->where('user_id', $userId)->whereIn('expense_id', $normal->pluck('id'))->pluck('expense_id')->flip();
        $personal = $view === 'normal' ? collect() : PersonalExpense::query()
            ->countedFor($userId)
            ->when($from && $to, fn (Builder $query) => $query->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->with(['category.parent', 'payers', 'moneyBacks'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->when($latest, fn (Builder $query) => $query->limit($latest))
            ->get()
            ->toBase();
        $copies = $normal->filter(fn (Expense $expense): bool => $copyIds->has($expense->id));
        if ($view === 'all') {
            $own = $personal->pluck('expense_id')->filter()->flip();
            $normal = $normal->reject(fn (Expense $expense): bool => $own->has($expense->id));
        }

        return [
            $normal->map(fn (Expense $expense): array => $this->row($expense, 'normal'))
                ->concat($personal->map(fn (PersonalExpense $expense): array => $this->row($expense, 'personal')))
                ->values(),
            round((float) $copies->sum(fn (Expense $expense): float => $expense->netAmount()), 2),
        ];
    }

    /**
     * The same rows from expenses that were found another way, like the filters of a list. Load category.parent and moneyBacks, and payers for personal ones.
     *
     * @param  Collection<int, Expense>|Collection<int, PersonalExpense>  $expenses
     * @return Collection<int, HubRow>
     */
    public function rowsOf(Collection $expenses, string $book): Collection
    {
        return $expenses->toBase()->map(fn (Expense|PersonalExpense $expense): array => $this->row($expense, $book))->values();
    }

    /**
     * @return HubRow
     */
    private function row(Expense|PersonalExpense $expense, string $book): array
    {
        $category = $expense->category?->mainName() ?? 'No category';

        return [
            'date' => $expense->date,
            'name' => $expense->description ?: $category,
            'amount' => $expense->netAmount(),
            'back' => $expense->moneyBackTotal(),
            'category' => $category,
            'color' => $expense->category?->mainCategory()->color,
            'method' => $expense->payment_method ?: 'Cash',
            'by' => $book === 'personal' ? $expense->paidByLabel() : null,
            'payers' => $book === 'personal' ? $this->payerParts($expense) : [],
            'book' => $book,
            'approx' => (bool) $expense->is_approximate,
            'url' => match (true) {
                (bool) $expense->is_approximate => route('approximations.index'),
                $book === 'personal' => route('personal-expenses.show', $expense),
                default => route('expenses.show', $expense),
            },
        ];
    }

    /**
     * What each person spent on a shared bill. Money back came to the user, so it comes off their part first.
     *
     * @return list<array{by: string, amount: float}>
     */
    private function payerParts(PersonalExpense $expense): array
    {
        $back = $expense->moneyBackTotal();
        $parts = [];
        foreach ($expense->payers->sortByDesc(fn (PersonalExpensePayer $payer): bool => $payer->isMe()) as $payer) {
            $taken = max(0, min($back, $payer->paid()));
            $back = round($back - $taken, 2);
            $parts[] = ['by' => $payer->name, 'amount' => round($payer->paid() - $taken, 2)];
        }

        return $parts;
    }

    /**
     * A bill several people paid counts for each with what they paid.
     *
     * @param  Collection<int, HubRow>  $rows
     * @return Collection<int, array{by: string, amount: float}>
     */
    private function byPayer(Collection $rows): Collection
    {
        return $rows->whereNotNull('by')->flatMap(fn (array $row): array => $row['payers'] ?: [['by' => $row['by'], 'amount' => $row['amount']]])->values();
    }

    /**
     * Totals by one field, highest first, with the total of the month before. Small ones are put together.
     *
     * @param  Collection<int, HubRow>  $rows
     * @param  Collection<int, HubRow>  $before
     * @return Collection<int, array{name: string, total: float, before: float}>
     */
    private function compare(Collection $rows, Collection $before, string $field): Collection
    {
        $old = $before->groupBy($field)->map($this->sum(...));
        $totals = $rows->groupBy($field)
            ->map(fn (Collection $group, string $name): array => ['name' => $name, 'total' => $this->sum($group), 'before' => (float) ($old[$name] ?? 0)])
            ->sortByDesc('total')
            ->values();

        return $totals->count() <= 8 ? $totals : $totals->take(7)->push([
            'name' => ($totals->count() - 7).' more',
            'total' => round((float) $totals->skip(7)->sum('total'), 2),
            'before' => round((float) $totals->skip(7)->sum('before'), 2),
        ]);
    }

    /**
     * @param  Collection<int, HubRow>  $rows
     */
    private function sum(Collection $rows): float
    {
        return round((float) $rows->sum('amount'), 2);
    }
}
