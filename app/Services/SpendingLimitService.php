<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\UserSetting;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One person's limits, apart for normal and personal expenses: in all per month, week or day, and per category
 * for a month. They only warn; saving always works.
 * What counts is the Normal or Personal total of the Finance Hub.
 *
 * @phpstan-type Limit array{period: string, label: string, limit: float, spent: float, left: float, percent: int, from: string, to: string}
 * @phpstan-type CategoryLimit array{book: string, category_id: int, ids: array<int, int>, period: string, label: string, limit: float, spent: float, left: float, percent: int, from: string, to: string}
 */
class SpendingLimitService
{
    public const PERIODS = ['month' => 'this month', 'week' => 'this week', 'day' => 'today'];

    public const PERIOD_NAMES = ['month' => 'A month', 'week' => 'A week (from Monday)', 'day' => 'A day'];

    public const WARN_AT = 80;

    /** @var array<string, class-string<ExpenseCategory|PersonalExpenseCategory>> */
    public const BOOKS = ['normal' => ExpenseCategory::class, 'personal' => PersonalExpenseCategory::class];

    public function __construct(private FinanceService $finance) {}

    private const KEYS = ['normal' => UserSetting::NORMAL_LIMITS, 'personal' => UserSetting::PERSONAL_LIMITS];

    /**
     * @return array<string, float> only the ones that are set
     */
    public function limits(int $userId, string $book = 'normal'): array
    {
        $saved = (array) UserSetting::getFor($userId, self::KEYS[$book], []);

        return collect(self::PERIODS)
            ->map(fn (string $label, string $period): float => (float) ($saved[$period] ?? 0))
            ->filter(fn (float $limit): bool => $limit > 0)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $limits  an empty one is no limit
     */
    public function save(int $userId, string $book, array $limits): void
    {
        UserSetting::setFor($userId, self::KEYS[$book], collect($limits)->only(array_keys(self::PERIODS))->filter()->map(fn (mixed $limit): float => round((float) $limit, 2))->all());
    }

    /**
     * Where each limit stands now.
     *
     * @param  array<int, int>  $except  expenses of this book left out: the one being edited or made real
     * @return Collection<int, Limit>
     */
    public function status(int $userId, array $except = [], string $book = 'normal'): Collection
    {
        $limits = $this->limits($userId, $book);
        if ($limits === []) {
            return collect();
        }

        $ranges = collect([
            'month' => [today()->startOfMonth(), today()->endOfMonth()],
            'week' => [today()->startOfWeek(), today()->endOfWeek()],
            'day' => [today(), today()],
        ])->intersectByKeys($limits)->map(fn (array $range): array => array_map(fn (CarbonInterface $date): string => $date->toDateString(), $range));

        $query = $this->counted($userId, $book, $ranges->min(0), $ranges->max(1));
        $table = $query->getModel()->getTable();
        $byDay = $query
            ->whereNotIn("{$table}.id", $except)
            ->selectRaw("{$table}.date, SUM({$table}.amount + COALESCE({$table}.gst_amount, 0)) as total")
            ->groupBy("{$table}.date")
            ->toBase()
            ->get();

        return $ranges->map(function (array $range, string $period) use ($limits, $byDay): array {
            [$from, $to] = $range;
            $spent = round((float) $byDay->filter(fn (object $day): bool => substr($day->date, 0, 10) >= $from && substr($day->date, 0, 10) <= $to)->sum('total'), 2);

            return [
                'period' => $period,
                'label' => self::PERIODS[$period],
                'limit' => $limits[$period],
                'spent' => $spent,
                'left' => round($limits[$period] - $spent, 2),
                'percent' => (int) floor($spent / $limits[$period] * 100),
                'from' => $from,
                'to' => $to,
            ];
        })->values();
    }

    /**
     * @return array<int, float> the limit a month by category id
     */
    public function categoryLimits(int $userId, string $book): array
    {
        $saved = (array) (((array) UserSetting::getFor($userId, UserSetting::CATEGORY_LIMITS, []))[$book] ?? []);

        return collect($saved)->map(fn (mixed $limit): float => (float) $limit)->filter(fn (float $limit): bool => $limit > 0)->all();
    }

    /**
     * Limits of categories that cannot be picked now (archived or merged) are kept, so they are back with the category.
     *
     * @param  array<string, array<int, float|string>>  $limits  by book and category id
     */
    public function saveCategoryLimits(int $userId, array $limits): void
    {
        $saved = collect(self::BOOKS)->map(function (string $model, string $book) use ($userId, $limits): array {
            $before = $this->categoryLimits($userId, $book);
            $shown = $model::query()->selectableFor($userId)->whereKey(array_keys($before))->pluck('id')->all();

            return array_map(fn (mixed $limit): float => round((float) $limit, 2), array_diff_key($before, array_flip($shown)) + ($limits[$book] ?? []));
        });

        UserSetting::setFor($userId, UserSetting::CATEGORY_LIMITS, $saved->all());
    }

    /**
     * Where each category limit stands this month, the fullest first. A main category counts its subcategories too.
     *
     * @param  array<int, int>  $except  expenses of this book left out: the one being edited or made real
     * @return Collection<int, CategoryLimit>
     */
    public function categoryStatus(int $userId, string $book, array $except = []): Collection
    {
        $limits = $this->categoryLimits($userId, $book);
        if ($limits === []) {
            return collect();
        }

        $categories = self::BOOKS[$book]::query()->selectableFor($userId)->whereKey(array_keys($limits))->with(['parent', 'children'])->get();
        $from = today()->startOfMonth()->toDateString();
        $to = today()->endOfMonth()->toDateString();
        $query = $this->counted($userId, $book, $from, $to);
        $table = $query->getModel()->getTable();
        $spentBy = $query
            ->whereNotIn("{$table}.id", $except)
            ->whereNotNull("{$table}.category_id")
            ->selectRaw("{$table}.category_id, SUM({$table}.amount + COALESCE({$table}.gst_amount, 0)) as total")
            ->groupBy("{$table}.category_id")
            ->toBase()
            ->pluck('total', 'category_id');

        return $categories->toBase()->map(function (ExpenseCategory|PersonalExpenseCategory $category) use ($book, $limits, $spentBy, $from, $to): array {
            $ids = [$category->id, ...$category->children->modelKeys()];
            $spent = round((float) $spentBy->only($ids)->sum(), 2);
            $limit = $limits[$category->id];

            return [
                'book' => $book,
                'category_id' => $category->id,
                'ids' => $ids,
                'period' => 'month',
                'label' => $category->label,
                'limit' => $limit,
                'spent' => $spent,
                'left' => round($limit - $spent, 2),
                'percent' => (int) floor($spent / $limit * 100),
                'from' => $from,
                'to' => $to,
            ];
        })->sortBy([['percent', 'desc'], ['label', 'asc']])->values();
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
