<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Period, Start date and End date of the standard filter box (x-filter-box). A period gives its own dates;
 * typed dates are "Custom". A page can add its own choices that are not dates, like "Late".
 */
final readonly class DateFilter
{
    public const PERIODS = [
        'all' => 'All time', 'today' => 'Today', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'custom' => 'Custom',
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

        [$from, $to] = self::ranges()[$period] ?? [self::day($request->input('from_date')), self::day($request->input('to_date'))];
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return new self(self::periodOf($from, $to), $from, $to);
    }

    /**
     * The first and last day of each period that has them.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ranges(): array
    {
        $today = today();
        $lastMonth = $today->copy()->startOfMonth()->subMonthNoOverflow();

        return array_map(fn (array $range): array => [$range[0]->toDateString(), $range[1]->toDateString()], [
            'today' => [$today, $today],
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

    private static function periodOf(?string $from, ?string $to): string
    {
        if ($from === null && $to === null) {
            return 'all';
        }

        return (string) (array_search([$from, $to], self::ranges(), true) ?: 'custom');
    }
}
