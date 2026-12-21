<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\SpendingLimit;
use App\Models\UserSetting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One person's limits, apart for normal and personal expenses: for all expenses or a category, for every month,
 * week or day, or for only one of them. "Only one" wins over "every" for its time. A change of "every" counts from
 * the running month, week or day, so earlier ones keep the limit they had. They only warn; saving always works.
 * What counts is the Normal or Personal total of the Finance Hub, worked out from the expenses each time.
 *
 * @phpstan-type Limit array{id: int, book: string, category_id: int, ids: array<int, int>, period: string, label: string, when: string, is_single: bool, limit: float, spent: float, left: float, percent: int, from: string, to: string}
 */
class SpendingLimitService
{
    public const PERIODS = ['month' => 'this month', 'week' => 'this week', 'day' => 'today'];

    public const WARN_AT = 80;

    /** How many months, weeks and days the history goes back */
    private const HISTORY = ['month' => 12, 'week' => 12, 'day' => 31];

    /** More months, weeks or days of one limit than this are one line in a report */
    private const MANY = 12;

    /** @var array<string, class-string<ExpenseCategory|PersonalExpenseCategory>> */
    public const BOOKS = ['normal' => ExpenseCategory::class, 'personal' => PersonalExpenseCategory::class];

    public function __construct(private FinanceService $finance) {}

    /**
     * First and last day of the month, week (from Monday) or day a date is in.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public static function range(string $period, CarbonInterface $date): array
    {
        return match ($period) {
            'month' => [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()->startOfDay()],
            'week' => [$date->copy()->startOfWeek(), $date->copy()->endOfWeek()->startOfDay()],
            default => [$date->copy()->startOfDay(), $date->copy()->startOfDay()],
        };
    }

    public static function nameOf(string $period, CarbonInterface $start): string
    {
        return match ($period) {
            'month' => $start->format('F Y'),
            'week' => $start->format('d M').' to '.$start->copy()->addDays(6)->format('d M Y'),
            default => $start->format('D, d M Y'),
        };
    }

    /**
     * Save a limit, or with no amount say that there is none. The same one is replaced.
     */
    public function set(int $userId, string $book, int $categoryId, string $period, bool $isSingle, CarbonInterface $date, ?float $amount): SpendingLimit
    {
        $start = self::range($period, $date)[0];
        $key = ['user_id' => $userId, 'book' => $book, 'category_id' => $categoryId, 'period' => $period, 'is_single' => $isSingle];
        $limit = SpendingLimit::query()->where($key)->whereDate('starts_on', $start->toDateString())->first()
            ?? new SpendingLimit([...$key, 'starts_on' => $start]);
        $limit->amount = $amount === null ? null : round($amount, 2);
        $limit->save();

        return $limit;
    }

    /**
     * "Only one" goes and the usual limit is back. "Every" stops from the running month, week or day.
     */
    public function remove(SpendingLimit $limit): void
    {
        if ($limit->is_single) {
            $limit->delete();

            return;
        }

        $stop = $this->set($limit->user_id, $limit->book, $limit->category_id, $limit->period, false, today(), null);
        $hasEarlier = SpendingLimit::query()
            ->where(['user_id' => $limit->user_id, 'book' => $limit->book, 'category_id' => $limit->category_id, 'period' => $limit->period, 'is_single' => false])
            ->whereDate('starts_on', '<', $stop->starts_on->toDateString())
            ->exists();
        if (! $hasEarlier) {
            $stop->delete();
        }
    }

    /**
     * Where the limits for all expenses stand now.
     *
     * @param  array<int, int>  $except  expenses of this book left out: the one being edited or made real
     * @return Collection<int, Limit>
     */
    public function status(int $userId, array $except = [], string $book = 'normal'): Collection
    {
        return $this->standing($userId, $book, $this->current($userId, $book)->where('category_id', 0), $except)
            ->sortBy(fn (array $limit): int => (int) array_search($limit['period'], array_keys(self::PERIODS), true))
            ->values();
    }

    /**
     * Where each category limit stands now, the fullest first. A main category counts its subcategories too.
     *
     * @param  array<int, int>  $except  expenses of this book left out: the one being edited or made real
     * @return Collection<int, Limit>
     */
    public function categoryStatus(int $userId, string $book, array $except = []): Collection
    {
        return $this->standing($userId, $book, $this->current($userId, $book)->where('category_id', '!=', 0), $except)
            ->sortBy([['percent', 'desc'], ['label', 'asc']])
            ->values();
    }

    /**
     * The limits as they are changed in Settings: the "every" that counts now, and each "only one" that is not over.
     *
     * @return Collection<int, SpendingLimit>
     */
    public function rows(int $userId, string $book): Collection
    {
        $slots = $this->slots($userId, $book);
        $categories = $this->categories($userId, $book, $slots->flatten(1)->pluck('category_id')->filter()->unique()->all());

        return $slots
            ->flatMap(fn (Collection $rows): Collection => $rows
                ->filter(fn (SpendingLimit $limit): bool => $limit->is_single && ! self::isOver($limit->period, $limit->starts_on))
                ->prepend($this->usual($rows))
                ->filter())
            ->filter(fn (SpendingLimit $limit): bool => $limit->category_id === 0 || $categories->has($limit->category_id))
            ->sortBy(fn (SpendingLimit $limit): array => [
                $limit->category_id === 0 ? '' : $categories[$limit->category_id]->label,
                array_search($limit->period, array_keys(self::PERIODS), true), $limit->is_single, $limit->starts_on->toDateString(),
            ])
            ->values();
    }

    /**
     * Save the rows of Settings. A known limit that is no longer among them is removed; one that did not change is left alone.
     *
     * @param  list<array{category_id: int, period: string, is_single: bool, date: CarbonInterface, amount: ?float}>  $rows
     * @param  array<int, int>  $known  what the person saw when the page was opened
     */
    public function save(int $userId, string $book, array $rows, array $known): void
    {
        $keyOf = fn (int $categoryId, string $period, bool $isSingle, CarbonInterface $date): string => implode('|', [
            $categoryId, $period, $isSingle ? self::range($period, $date)[0]->toDateString() : 'every',
        ]);
        $saved = $this->rows($userId, $book)->keyBy(fn (SpendingLimit $limit): string => $keyOf($limit->category_id, $limit->period, $limit->is_single, $limit->starts_on));
        $rows = collect($rows)->keyBy(fn (array $row): string => $keyOf($row['category_id'], $row['period'], $row['is_single'], $row['date']));

        DB::transaction(function () use ($userId, $book, $saved, $rows, $known): void {
            $saved->diffKeys($rows)->whereIn('id', $known)->each(fn (SpendingLimit $limit) => $this->remove($limit));
            foreach ($rows as $key => $row) {
                if (! $saved->has($key) || $saved[$key]->amount !== $row['amount']) {
                    $this->set($userId, $book, $row['category_id'], $row['period'], $row['is_single'], $row['date'], $row['amount']);
                }
            }
        });
    }

    public static function isOver(string $period, CarbonInterface $date): bool
    {
        return self::range($period, $date)[1]->lt(today());
    }

    /**
     * What a limit can be set for. Voluntary spending is in no total, so a limit would never count anything.
     *
     * @return Collection<int, ExpenseCategory|PersonalExpenseCategory>
     */
    public function choices(int $userId, string $book): Collection
    {
        return self::BOOKS[$book]::query()->selectableFor($userId)->with('parent')->get()->toBase()
            ->reject(fn (ExpenseCategory|PersonalExpenseCategory $category): bool => (bool) $category->is_voluntary)
            ->values();
    }

    /**
     * Each month, week or day up to now with its limit then and what was spent, the latest first.
     *
     * @return Collection<int, array{name: string, isNow: bool, limit: ?float, spent: float, left: ?float}>
     */
    public function history(int $userId, string $book, int $categoryId, string $period): Collection
    {
        [$now, $end] = self::range($period, today());
        $starts = collect(range(0, self::HISTORY[$period] - 1))->map(fn (int $back): CarbonInterface => match ($period) {
            'month' => $now->copy()->subMonthsNoOverflow($back),
            'week' => $now->copy()->subWeeks($back),
            default => $now->copy()->subDays($back),
        });
        $limits = $this->slots($userId, $book)->get("{$categoryId}|{$period}", collect());
        $ids = $categoryId === 0 ? null : $this->idsOf($this->categories($userId, $book, [$categoryId])->get($categoryId));
        $spent = $this->spent($userId, $book, $starts->last()->toDateString(), $end->toDateString());

        $rows = $starts->map(function (CarbonInterface $start) use ($period, $limits, $ids, $spent, $now): array {
            $limit = $this->pick($limits, $start->toDateString())?->amount;
            $sum = $this->sum($spent, $start->toDateString(), self::range($period, $start)[1]->toDateString(), $ids);

            return [
                'name' => self::nameOf($period, $start),
                'isNow' => $start->equalTo($now),
                'limit' => $limit,
                'spent' => $sum,
                'left' => $limit === null ? null : round($limit - $sum, 2),
            ];
        });

        // Nothing to say about the time before the first limit or expense
        $last = $rows->keys()->filter(fn (int $key): bool => $key === 0 || $rows[$key]['limit'] !== null || $rows[$key]['spent'] > 0)->max();

        return $rows->take($last + 1);
    }

    /**
     * The limits that counted in these days, up to today. A month or week that is only partly in them counts whole.
     * Above MANY of one limit they are one line, with how many of them went over.
     *
     * @return Collection<int, array{book: string, label: string, name: string, limit: ?float, spent: float, left: ?float, over: int}>
     */
    public function between(int $userId, string $book, ?string $from, ?string $to): Collection
    {
        $slots = $this->slots($userId, $book);
        $categories = $this->categories($userId, $book, $slots->flatten(1)->pluck('category_id')->filter()->unique()->all());
        $slots = $slots->filter(fn (Collection $rows): bool => $rows->first()->category_id === 0 || $categories->has($rows->first()->category_id));
        $first = max($from ?? '', (string) $slots->flatten(1)->min(fn (SpendingLimit $limit): string => $limit->starts_on->toDateString()));
        $last = min($to ?? today()->toDateString(), today()->toDateString());
        if ($slots->isEmpty() || $first > $last) {
            return collect();
        }
        $spent = $this->spent($userId, $book, Carbon::parse($first)->subMonth()->toDateString(), Carbon::parse($last)->addMonth()->toDateString());

        return $slots
            ->sortBy(fn (Collection $rows): array => [$categories->get($rows->first()->category_id)->label ?? '', array_search($rows->first()->period, array_keys(self::PERIODS), true)])
            ->flatMap(function (Collection $rows) use ($categories, $spent, $book, $first, $last): array {
                $period = $rows->first()->period;
                $category = $categories->get($rows->first()->category_id);
                $ids = $this->idsOf($category);
                $found = [];
                for ($start = self::range($period, Carbon::parse($first))[0]; $start->toDateString() <= $last; $start = $start->copy()->add(1, $period)) {
                    $limit = $this->pick($rows, $start->toDateString())?->amount;
                    if ($limit === null) {
                        continue;
                    }
                    $sum = $this->sum($spent, $start->toDateString(), self::range($period, $start)[1]->toDateString(), $ids);
                    $found[] = [
                        'book' => $book, 'label' => $category->label ?? 'All expenses', 'name' => self::nameOf($period, $start),
                        'limit' => $limit, 'spent' => $sum, 'left' => round($limit - $sum, 2), 'over' => (int) ($sum > $limit),
                    ];
                }
                if (count($found) <= self::MANY) {
                    return $found;
                }

                return [[
                    ...$found[0], 'name' => count($found)." {$period}s",
                    'limit' => count(array_unique(array_column($found, 'limit'))) === 1 ? $found[0]['limit'] : null,
                    'spent' => round(array_sum(array_column($found, 'spent')), 2), 'left' => null, 'over' => array_sum(array_column($found, 'over')),
                ]];
            })
            ->values();
    }

    /**
     * How last week and last month went, for limits of all expenses, until the user closes it.
     *
     * @return Collection<int, array{key: string, text: string, detail: string, isOver: bool}>
     */
    public function results(int $userId, string $book): Collection
    {
        $seen = (array) UserSetting::getFor($userId, UserSetting::LIMIT_RESULTS_SEEN, []);
        $slots = $this->slots($userId, $book);

        return collect(['week' => today()->startOfWeek()->subWeek(), 'month' => today()->startOfMonth()->subMonthNoOverflow()])
            ->map(function (CarbonInterface $start, string $period) use ($userId, $book, $slots, $seen): ?array {
                $limit = $this->pick($slots->get("0|{$period}", collect()), $start->toDateString())?->amount;
                $key = "{$book}-{$period}-{$start->toDateString()}";
                if ($limit === null || in_array($key, $seen, true)) {
                    return null;
                }
                [$from, $to] = array_map(fn (CarbonInterface $date): string => $date->toDateString(), self::range($period, $start));
                $sum = $this->sum($this->spent($userId, $book, $from, $to), $from, $to);
                $left = round($limit - $sum, 2);

                return [
                    'key' => $key,
                    'text' => ucfirst($book)." expenses last {$period}: ₹".number_format(abs($left), 2).($left < 0 ? ' over' : ' left'),
                    'detail' => self::nameOf($period, $start).', ₹'.number_format($sum, 2).' of ₹'.number_format($limit, 2),
                    'isOver' => $left < 0,
                ];
            })
            ->filter()
            ->values();
    }

    public function closeResult(int $userId, string $key): void
    {
        $seen = (array) UserSetting::getFor($userId, UserSetting::LIMIT_RESULTS_SEEN, []);
        // Only the latest can still be shown, so a short list is enough
        UserSetting::setFor($userId, UserSetting::LIMIT_RESULTS_SEEN, array_slice(array_values(array_unique([...$seen, $key])), -12));
    }

    /**
     * The limits that count now.
     *
     * @return Collection<int, SpendingLimit>
     */
    private function current(int $userId, string $book): Collection
    {
        return $this->slots($userId, $book)
            ->map(fn (Collection $rows): ?SpendingLimit => $this->pick($rows, self::range($rows->first()->period, today())[0]->toDateString()))
            ->filter(fn (?SpendingLimit $limit): bool => $limit?->amount !== null)
            ->values();
    }

    /**
     * Everything saved, by category and period.
     *
     * @return Collection<string, Collection<int, SpendingLimit>>
     */
    private function slots(int $userId, string $book): Collection
    {
        return SpendingLimit::query()
            ->where(['user_id' => $userId, 'book' => $book])
            ->orderBy('starts_on')
            ->get()
            ->toBase()
            ->groupBy(fn (SpendingLimit $limit): string => "{$limit->category_id}|{$limit->period}");
    }

    /**
     * The "every" that counts now, unless it was stopped.
     *
     * @param  Collection<int, SpendingLimit>  $rows  of one category and period, the earliest first
     */
    private function usual(Collection $rows): ?SpendingLimit
    {
        $limit = $this->pick($rows->where('is_single', false), self::range($rows->first()->period, today())[0]->toDateString());

        return $limit?->amount === null ? null : $limit;
    }

    /**
     * @param  Collection<int, SpendingLimit>  $rows  of one category and period, the earliest first
     */
    private function pick(Collection $rows, string $start): ?SpendingLimit
    {
        return $rows->first(fn (SpendingLimit $limit): bool => $limit->is_single && $limit->starts_on->toDateString() === $start)
            ?? $rows->last(fn (SpendingLimit $limit): bool => ! $limit->is_single && $limit->starts_on->toDateString() <= $start);
    }

    /**
     * @param  Collection<int, SpendingLimit>  $limits
     * @param  array<int, int>  $except
     * @return Collection<int, Limit>
     */
    private function standing(int $userId, string $book, Collection $limits, array $except): Collection
    {
        $categories = $this->categories($userId, $book, $limits->pluck('category_id')->filter()->unique()->all());
        $limits = $limits->filter(fn (SpendingLimit $limit): bool => $limit->category_id === 0 || $categories->has($limit->category_id));
        if ($limits->isEmpty()) {
            return collect();
        }

        $ranges = $limits->pluck('period')->unique()->mapWithKeys(fn (string $period): array => [
            $period => array_map(fn (CarbonInterface $date): string => $date->toDateString(), self::range($period, today())),
        ]);
        $spent = $this->spent($userId, $book, $ranges->min(0), $ranges->max(1), $except);

        return $limits->map(function (SpendingLimit $limit) use ($categories, $ranges, $spent, $book): array {
            [$from, $to] = $ranges[$limit->period];
            $category = $categories->get($limit->category_id);
            $ids = $this->idsOf($category);
            $sum = $this->sum($spent, $from, $to, $ids);

            return [
                'id' => $limit->id,
                'book' => $book,
                'category_id' => $limit->category_id,
                'ids' => $ids ?? [],
                'period' => $limit->period,
                'label' => $category?->label ?? self::PERIODS[$limit->period],
                'when' => self::PERIODS[$limit->period],
                'is_single' => $limit->is_single,
                'limit' => $limit->amount,
                'spent' => $sum,
                'left' => round($limit->amount - $sum, 2),
                'percent' => (int) floor($sum / $limit->amount * 100),
                'from' => $from,
                'to' => $to,
            ];
        })->values();
    }

    /**
     * Archived and merged categories are left out; their limits are back with them.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, ExpenseCategory|PersonalExpenseCategory>
     */
    private function categories(int $userId, string $book, array $ids): Collection
    {
        return $ids === [] ? collect() : self::BOOKS[$book]::query()->selectableFor($userId)->whereKey($ids)->with(['parent', 'children'])->get()->toBase()->keyBy('id');
    }

    /**
     * @return array<int, int>|null
     */
    private function idsOf(ExpenseCategory|PersonalExpenseCategory|null $category): ?array
    {
        return $category === null ? null : [$category->id, ...$category->children->modelKeys()];
    }

    /**
     * @param  Collection<int, object>  $spent
     * @param  array<int, int>|null  $ids  only these categories
     */
    private function sum(Collection $spent, string $from, string $to, ?array $ids = null): float
    {
        return round((float) $spent
            ->filter(fn (object $row): bool => substr($row->date, 0, 10) >= $from && substr($row->date, 0, 10) <= $to && ($ids === null || in_array((int) $row->category_id, $ids, true)))
            ->sum('total'), 2);
    }

    /**
     * What is in the total of this book, by day and category, after refunds and money paid back.
     *
     * @param  array<int, int>  $except
     * @return Collection<int, object>
     */
    private function spent(int $userId, string $book, string $from, string $to, array $except = []): Collection
    {
        $query = $this->counted($userId, $book, $from, $to);
        $table = $query->getModel()->getTable();

        $net = $query->getModel()::netSql();

        return $query
            ->joinMoneyBack()
            ->whereNotIn("{$table}.id", $except)
            ->selectRaw("{$table}.date, {$table}.category_id, SUM({$net}) as total")
            ->groupBy("{$table}.date", "{$table}.category_id")
            ->toBase()
            ->get();
    }

    /**
     * The expenses in the total of this book.
     *
     * @return Builder<Expense>|Builder<PersonalExpense>
     */
    private function counted(int $userId, string $book, string $from, string $to): Builder
    {
        return $book === 'personal'
            ? PersonalExpense::query()->countedFor($userId)->whereBetween('date', [$from, $to])
            : $this->finance->expenseBaseQuery($userId, $from, $to);
    }
}
