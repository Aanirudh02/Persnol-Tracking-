<?php

namespace App\Services;

use App\Models\UserSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One person's limits for normal expenses: per month, week and day. They only warn; saving always works.
 * What counts is the Normal total of the Finance Hub.
 *
 * @phpstan-type Limit array{period: string, label: string, limit: float, spent: float, left: float, percent: int, from: string, to: string}
 */
class SpendingLimitService
{
    public const PERIODS = ['month' => 'this month', 'week' => 'this week', 'day' => 'today'];

    public const WARN_AT = 80;

    public function __construct(private FinanceService $finance) {}

    /**
     * @return array<string, float> only the ones that are set
     */
    public function limits(int $userId): array
    {
        $saved = (array) UserSetting::getFor($userId, UserSetting::NORMAL_LIMITS, []);

        return collect(self::PERIODS)
            ->map(fn (string $label, string $period): float => (float) ($saved[$period] ?? 0))
            ->filter(fn (float $limit): bool => $limit > 0)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $limits  an empty one is no limit
     */
    public function save(int $userId, array $limits): void
    {
        UserSetting::setFor($userId, UserSetting::NORMAL_LIMITS, collect($limits)->only(array_keys(self::PERIODS))->filter()->map(fn (mixed $limit): float => round((float) $limit, 2))->all());
    }

    /**
     * Where each limit stands now.
     *
     * @param  array<int, int>  $except  normal expenses left out: the one being edited or made real
     * @return Collection<int, Limit>
     */
    public function status(int $userId, array $except = []): Collection
    {
        $limits = $this->limits($userId);
        if ($limits === []) {
            return collect();
        }

        $ranges = collect([
            'month' => [today()->startOfMonth(), today()->endOfMonth()],
            'week' => [today()->startOfWeek(), today()->endOfWeek()],
            'day' => [today(), today()],
        ])->intersectByKeys($limits)->map(fn (array $range): array => array_map(fn (CarbonInterface $date): string => $date->toDateString(), $range));

        $byDay = $this->finance->expenseBaseQuery($userId, $ranges->min(0), $ranges->max(1))
            ->whereNotIn('expenses.id', $except)
            ->selectRaw('expenses.date, SUM(expenses.amount + COALESCE(expenses.gst_amount, 0)) as total')
            ->groupBy('expenses.date')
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
}
