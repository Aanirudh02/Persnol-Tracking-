<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Period, Start date and End date of the standard filter box (x-filter-box). A period gives its own dates;
 * typed dates are "Custom". A page can add its own choices that are not dates, like "Late".
 */
final readonly class DateFilter
{
    public const PERIODS = [
        'all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'last_week' => 'Last week', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'custom' => 'Custom',
    ];

    private function __construct(public string $period, public ?string $from, public ?string $to) {}

    /**
     * @param  array<string, string>  $special  the page's own choices
     */
    public static function fromRequest(Request $request, array $special = []): self
    {
        $period = $request->input('period');
        $period = is_string($period) ? $period : '';
        if (isset($special[$period])) {
            return new self($period, null, null);
        }

        [$from, $to] = self::ranges()[$period] ?? self::olderLink($period, $request) ?? [self::day($request->input('from_date')), self::day($request->input('to_date'))];
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return new self(self::periodOf($from, $to), $from, $to);
    }

    public static function between(string $from, string $to): self
    {
        return new self(self::periodOf($from, $to), $from, $to);
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    public function apply(Builder $query, string $column = 'date'): Builder
    {
        return $query
            ->when($this->from, fn (Builder $query, string $day) => $query->whereDate($column, '>=', $day))
            ->when($this->to, fn (Builder $query, string $day) => $query->whereDate($column, '<=', $day));
    }

    /**
     * "This month", or the dates when they are the person's own.
     */
    public function label(): string
    {
        if ($this->period !== 'custom') {
            return self::PERIODS[$this->period] ?? '';
        }
        $show = fn (?string $day): ?string => $day === null ? null : CarbonImmutable::parse($day)->format('d M Y');

        return match (true) {
            $this->from === null => 'Until '.$show($this->to),
            $this->to === null => 'From '.$show($this->from),
            $this->from === $this->to => $show($this->from),
            default => $show($this->from).' to '.$show($this->to),
        };
    }

    /**
     * What a link needs to open a page with these dates.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return ['period' => $this->period, ...($this->period === 'custom' ? array_filter(['from_date' => $this->from, 'to_date' => $this->to]) : [])];
    }

    /**
     * The days in full: "1 to 31 December 2026".
     */
    public function days(): string
    {
        [$from, $to] = array_map(fn (?string $day): ?CarbonImmutable => $day === null ? null : CarbonImmutable::parse($day), [$this->from, $this->to]);

        return match (true) {
            $from === null && $to === null => self::PERIODS['all'],
            $from === null => 'Until '.$to->format('j F Y'),
            $to === null => 'From '.$from->format('j F Y'),
            $from->equalTo($to) => $from->format('j F Y'),
            $from->isSameMonth($to) => $from->format('j').' to '.$to->format('j F Y'),
            $from->isSameYear($to) => $from->format('j F').' to '.$to->format('j F Y'),
            default => $from->format('j F Y').' to '.$to->format('j F Y'),
        };
    }

    /**
     * For a heading: "December 2026" or "2026" when it is all of it, else the days.
     */
    public function title(): string
    {
        if ($this->from !== null && $this->to !== null) {
            $from = CarbonImmutable::parse($this->from);
            foreach (['F Y' => [$from->startOfMonth(), $from->endOfMonth()], 'Y' => [$from->startOfYear(), $from->endOfYear()]] as $format => [$first, $last]) {
                if ($this->from === $first->toDateString() && $this->to === $last->toDateString()) {
                    return $from->format($format);
                }
            }
        }

        return $this->days();
    }

    /**
     * The first and last day of each period that has them.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ranges(): array
    {
        $today = today();
        $lastWeek = $today->copy()->startOfWeek()->subWeek();
        $lastMonth = $today->copy()->startOfMonth()->subMonthNoOverflow();

        return array_map(fn (array $range): array => [$range[0]->toDateString(), $range[1]->toDateString()], [
            'today' => [$today, $today],
            'week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            'last_week' => [$lastWeek, $lastWeek->copy()->endOfWeek()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last_month' => [$lastMonth, $lastMonth->copy()->endOfMonth()],
            'year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
        ]);
    }

    /**
     * A real "Y-m-d" date, or null.
     */
    public static function day(mixed $date): ?string
    {
        return is_string($date) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $date : null;
    }

    /**
     * A real "Y-m" month, or null.
     */
    public static function month(mixed $month): ?string
    {
        return is_string($month) && self::day($month.'-01') !== null ? $month : null;
    }

    /**
     * Saved links from before the filter box: ?month=2026-11 and ?period=day.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function olderLink(string $period, Request $request): ?array
    {
        $month = $request->input('month');
        $month = is_string($month) && ! $request->filled('from_date') && ! $request->filled('to_date') ? self::day($month.'-01') : null;

        return match (true) {
            $month !== null => [$month, CarbonImmutable::parse($month)->endOfMonth()->toDateString()],
            $period === 'day' => self::ranges()['today'],
            default => null,
        };
    }

    private static function periodOf(?string $from, ?string $to): string
    {
        if ($from === null && $to === null) {
            return 'all';
        }

        return (string) (array_search([$from, $to], self::ranges(), true) ?: 'custom');
    }
}
