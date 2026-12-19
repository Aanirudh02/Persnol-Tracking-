<?php

namespace App\Services;

use App\Support\DateFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The charts of the PDF sheet, worked out on the server so they are there when the browser saves the page.
 * The views in components/report only draw them.
 *
 * @phpstan-import-type ReportRow from ReportService
 *
 * @phpstan-type Part array{name: string, amount: float, color: string}
 */
class ReportCharts
{
    public const GREY = '#94a3b8';

    private const MORE = '#64748b';

    private const LEFT = '#cbd5e1';

    /** Above this many the smallest are put together as "3 more"; the list of bars still has each of them */
    private const MOST = 8;

    /** More months than this are shown as years */
    private const MOST_MONTHS = 18;

    /**
     * Totals by category (an income's source) or method, the highest first. "Cash" and "cash" are the same.
     *
     * @param  Collection<int, ReportRow>  $rows
     * @return list<Part>
     */
    public function totals(Collection $rows, string $by = 'category'): array
    {
        return $rows->groupBy(fn (array $row): string => mb_strtolower($row[$by]))
            ->map(fn (Collection $group): array => [
                'name' => $group->first()[$by],
                'amount' => round((float) $group->sum('amount'), 2),
                'color' => $this->color($group->first()[$by === 'method' ? 'methodColor' : 'color'] ?? null),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * @param  list<Part>  $totals
     * @return list<Part>
     */
    public function few(array $totals): array
    {
        if (count($totals) <= self::MOST) {
            return $totals;
        }
        $small = array_slice($totals, self::MOST - 1);

        return [...array_slice($totals, 0, self::MOST - 1), ['name' => count($small).' more', 'amount' => round(array_sum(array_column($small, 'amount')), 2), 'color' => self::MORE]];
    }

    /**
     * Week by week inside one month, else month by month or year by year. Null when there is only one.
     *
     * @param  Collection<int, ReportRow>  $rows
     * @return array{title: string, columns: list<array{label: string, total: float, parts: list<Part>}>, max: float, key: list<Part>}|null
     */
    public function stacks(Collection $rows, DateFilter $dates): ?array
    {
        [$from, $to] = $this->span($rows, $dates);
        [$title, $times] = $this->times($from, $to);
        if (count($times) < 2 || $rows->sum('amount') <= 0) {
            return null;
        }
        $key = $this->few($this->totals($rows));
        $named = array_map(fn (array $part): string => mb_strtolower($part['name']), count($key) < count($this->totals($rows)) ? array_slice($key, 0, -1) : $key);
        $columns = array_map(function (array $time) use ($rows, $key, $named): array {
            $amounts = array_fill(0, count($key), 0.0);
            foreach ($this->within($rows, $time) as $row) {
                $at = array_search(mb_strtolower($row['category']), $named, true);
                $amounts[$at === false ? count($key) - 1 : $at] += $row['amount'];
            }
            $parts = array_map(fn (array $part, float $amount): array => [...$part, 'amount' => round($amount, 2)], $key, $amounts);

            return ['label' => $time['label'], 'total' => round(array_sum($amounts), 2), 'parts' => array_values(array_filter($parts, fn (array $part): bool => $part['amount'] > 0))];
        }, $times);

        return ['title' => $title, 'columns' => $columns, 'max' => max(array_column($columns, 'total')), 'key' => $key];
    }

    /**
     * What is left after normal expenses, from nothing on the first day. Below zero when more was spent.
     * The width is that of the drawing: a phone gets a narrow one, so the words in it stay big enough to read.
     *
     * @param  Collection<int, ReportRow>  $income
     * @param  Collection<int, ReportRow>  $expenses
     * @return array{width: int, area: string, line: string, zero: float, grid: list<array{y: float, label: string}>, days: list<array{x: float, label: string}>, dots: list<array{x: float, y: float}>, labels: list<array{x: float, y: float, anchor: string, text: string}>, left: float, lowest: float, lowestOn: string}|null
     */
    public function left(Collection $income, Collection $expenses, DateFilter $dates, int $width = 700): ?array
    {
        [$from, $to] = $this->span($income->concat($expenses), $dates);
        $days = (int) $from->diffInDays($to);
        if ($days < 1 || $income->isEmpty()) {
            return null;
        }
        $byDay = fn (Collection $rows): Collection => $rows->groupBy(fn (array $row): string => $row['date']->toDateString())->map(fn (Collection $group): float => (float) $group->sum('amount'));
        [$in, $out] = [$byDay($income), $byDay($expenses)];
        $now = 0.0;
        $points = $in->keys()->concat($out->keys())->unique()->sort()->values()
            ->map(function (string $day) use (&$now, $in, $out, $from): array {
                $now = round($now + ($in[$day] ?? 0) - ($out[$day] ?? 0), 2);

                return ['day' => (int) $from->diffInDays(CarbonImmutable::parse($day)), 'amount' => $now, 'in' => $in[$day] ?? 0.0];
            });
        $lowest = $points->sortBy('amount')->first();
        [$low, $high, $step] = $this->scale(min(0.0, $lowest['amount']), max(0.0, $points->max('amount')));

        $x = fn (int $day): float => round(46 + $day / $days * ($width - 74), 1);
        $y = fn (float $amount): float => round(150 - ($amount - $low) / ($high - $low) * 130, 1);
        $line = 'M'.$x(0).' '.$y(0.0);
        foreach ($points as $point) {
            $line .= 'H'.$x($point['day']).'V'.$y($point['amount']);
        }
        $line .= 'H'.$x($days);

        // The biggest incomes get their amount, where the line does not run through it
        $labels = [];
        foreach ($points->where('in', '>', 0)->sortByDesc('in') as $point) {
            $at = $x($point['day']);
            $isLate = $at > $width - 130;
            [$start, $end] = $isLate ? [$at - 100, $at] : [$at, $at + 100];
            $isFree = $points->every(fn (array $other): bool => $other['amount'] <= $point['amount'] || $x($other['day']) < $start || $x($other['day']) > $end)
                && collect($labels)->every(fn (array $label): bool => abs($label['x'] - $at) >= 210);
            if (count($labels) < 3 && $isFree) {
                $labels[] = ['x' => $at, 'y' => $y($point['amount']) - 9, 'anchor' => $isLate ? 'end' : 'start', 'text' => '+'.ReportService::rupees($point['in'])];
            }
        }
        $lines = (int) round(($high - $low) / $step);
        $format = $days > 550 ? 'M Y' : ($from->isSameYear($to) ? 'j M' : 'j M y');

        return [
            'width' => $width,
            'area' => $line.'V'.$y(0.0).'H'.$x(0).'Z',
            'line' => $line,
            'zero' => $y(0.0),
            'grid' => array_map(fn (int $at): array => ['y' => $y($low + $at * $step), 'label' => $this->short($low + $at * $step)], range(0, $lines)),
            'days' => array_map(fn (int $day): array => ['x' => $x($day), 'label' => $from->addDays($day)->format($format)], array_values(array_unique(array_map(fn (int $at): int => (int) round($days * $at / min(4, $days)), range(0, min(4, $days)))))),
            'dots' => $points->where('in', '>', 0)->take(60)->map(fn (array $point): array => ['x' => $x($point['day']), 'y' => $y($point['amount'])])->values()->all(),
            'labels' => $labels,
            'left' => $now,
            'lowest' => $lowest['amount'],
            'lowestOn' => $from->addDays($lowest['day'])->format('j F'),
        ];
    }

    /**
     * Where the income went: the expenses and what is left, against the income. When more was spent the second bar is longer.
     *
     * @param  Collection<int, ReportRow>  $expenses
     * @return array{width: float, parts: list<Part>, over: float}|null
     */
    public function went(float $income, Collection $expenses): ?array
    {
        $spent = round((float) $expenses->sum('amount'), 2);
        if ($income <= 0) {
            return null;
        }
        $left = round($income - $spent, 2);

        return [
            'width' => $left < 0 ? $income / $spent * 100 : 100,
            'parts' => [...$this->few($this->totals($expenses)), ...($left > 0 ? [['name' => 'Left', 'amount' => $left, 'color' => self::LEFT]] : [])],
            'over' => max(0.0, -$left),
        ];
    }

    /**
     * The days month by month compares: those of the report, or the six months up to it when it is inside one month.
     */
    public function comparedDates(DateFilter $dates): DateFilter
    {
        if ($dates->from === null || $dates->to === null || substr($dates->from, 0, 7) !== substr($dates->to, 0, 7)) {
            return $dates;
        }
        $month = CarbonImmutable::parse($dates->from)->startOfMonth();

        return DateFilter::between($month->subMonths(5)->toDateString(), $month->endOfMonth()->toDateString());
    }

    /**
     * Income beside expenses, month by month or year by year.
     *
     * @param  Collection<int, ReportRow>  $income
     * @param  Collection<int, ReportRow>  $expenses
     * @return array{title: string, columns: list<array{label: string, income: float, expenses: float}>, max: float}|null
     */
    public function pairs(Collection $income, Collection $expenses, DateFilter $dates): ?array
    {
        [$title, $times] = $this->times(...$this->span($income->concat($expenses), $dates), withWeeks: false);
        $columns = array_map(fn (array $time): array => [
            'label' => $time['label'], 'income' => (float) $this->within($income, $time)->sum('amount'), 'expenses' => (float) $this->within($expenses, $time)->sum('amount'),
        ], $times);
        // Nothing to say about the time before the first entry
        while ($columns !== [] && $columns[0]['income'] + $columns[0]['expenses'] <= 0) {
            array_shift($columns);
        }

        return count($columns) < 2 ? null : ['title' => $title, 'columns' => $columns, 'max' => max(...array_column($columns, 'income'), ...array_column($columns, 'expenses'))];
    }

    /**
     * "12.3K", "1.5L" (lakh), "2Cr" (crore), where a whole amount has no room.
     */
    public function short(float $amount): string
    {
        $size = abs($amount);
        [$part, $unit] = match (true) {
            $size >= 9999500 => [1e7, 'Cr'],
            $size >= 99950 => [1e5, 'L'],
            $size >= 999.5 => [1e3, 'K'],
            default => [1, ''],
        };

        return ($amount < 0 ? '−' : '').rtrim(rtrim(number_format($size / $part, $unit === '' ? 0 : 1, '.', ''), $unit === '' ? '' : '0'), '.').$unit;
    }

    /**
     * Only a colour goes into the page, whatever an old category holds.
     */
    private function color(?string $color): string
    {
        return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', (string) $color) === 1 ? (string) $color : self::GREY;
    }

    /**
     * The first and last day to draw: not further than today, unless there are entries after it.
     *
     * @param  Collection<int, ReportRow>  $rows
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function span(Collection $rows, DateFilter $dates): array
    {
        $days = $rows->map(fn (array $row): string => $row['date']->toDateString());
        $today = today()->toDateString();
        $from = $dates->from ?? $days->min() ?? $today;
        $to = min($dates->to ?? '9999-12-31', max($days->max() ?? '', $today));
        if ($dates->to === null) {
            $to = $days->max() ?? $today;
        }

        return [CarbonImmutable::parse($from), CarbonImmutable::parse(max($from, $to))];
    }

    /**
     * @return array{0: string, 1: list<array{label: string, from: string, to: string}>}
     */
    private function times(CarbonImmutable $from, CarbonImmutable $to, bool $withWeeks = true): array
    {
        $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
        [$title, $unit] = match (true) {
            $withWeeks && $months === 1 => ['Week by week', 'week'],
            $months <= self::MOST_MONTHS => ['Month by month', 'month'],
            default => ['Year by year', 'year'],
        };
        $times = [];
        for ($start = $from; $start->lte($to); $start = $end->addDay()) {
            $end = $start->endOf($unit)->startOfDay()->min($to);
            $times[] = [
                'label' => match ($unit) {
                    'week' => $start->day === $end->day ? (string) $start->day : "{$start->day} to {$end->day}",
                    'month' => $start->format($from->isSameYear($to) ? 'M' : 'M y'),
                    default => $start->format('Y'),
                },
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ];
        }

        return [$title, $times];
    }

    /**
     * @param  Collection<int, ReportRow>  $rows
     * @param  array{from: string, to: string}  $time
     * @return Collection<int, ReportRow>
     */
    private function within(Collection $rows, array $time): Collection
    {
        return $rows->filter(fn (array $row): bool => $row['date']->toDateString() >= $time['from'] && $row['date']->toDateString() <= $time['to']);
    }

    /**
     * Round numbers around the amounts, with about four steps.
     *
     * @return array{0: float, 1: float, 2: float} lowest, highest, step
     */
    private function scale(float $low, float $high): array
    {
        $rough = max($high - $low, 1) / 4;
        $power = 10 ** floor(log10($rough));
        $step = collect([1, 2, 2.5, 5, 10])->first(fn (float|int $size): bool => $size * $power >= $rough) * $power;

        return [floor($low / $step) * $step, max(ceil($high / $step), floor($low / $step) + 1) * $step, $step];
    }
}
