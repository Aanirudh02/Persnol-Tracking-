<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\RecurringMark;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What is due next, worked out from the entries each time and never saved. Another kind of entry can join
 * the list by giving the same row: date, name, kind, amount and links.
 *
 * @phpstan-import-type Entry from RecurringEntries
 *
 * @phpstan-type DueRow array{date: CarbonInterface, name: string, kind: string, amount: ?float, about: bool, incoming: bool, url: string, add_url: string, add_label: string}
 */
class ComingUpService
{
    public const KINDS = ['normal' => 'Normal expense', 'personal' => 'Family expense', 'income' => 'Income'];

    private const ADD_ROUTES = ['normal' => 'expenses.create', 'personal' => 'personal-expenses.create', 'income' => 'income.create'];

    public function __construct(private RecurringEntries $entries) {}

    /**
     * The next date of an item; null for daily and no-fixed-time items, stopped ones, and when there is
     * nothing to work it out from yet.
     *
     * @param  Collection<int, Entry>  $entries  oldest first
     */
    public function nextDate(RecurringMark $mark, Collection $entries): ?CarbonInterface
    {
        [$next, $day] = $this->firstDue($mark, $entries) ?? [null, null];

        // "Still running": the missed turns are over, the next one is after that answer
        if ($next !== null && $mark->asked_on && $next->lt($mark->asked_on)) {
            $first = $next;
            for ($turn = 1; $next->lt($mark->asked_on) && $turn < 500; $turn++) {
                $next = $mark->timing()->after($first, $turn, $day);
            }
        }

        return $next;
    }

    /**
     * The amount to expect: the last one when the price is steady, the middle of the last few when it goes
     * up and down.
     *
     * @param  Collection<int, Entry>  $entries
     * @return array{amount: ?float, about: bool}
     */
    public function expectedAmount(RecurringMark $mark, Collection $entries): array
    {
        $amounts = $entries->take(-(int) config('recurring.recent_amounts'))->pluck('amount')->values();
        if ($amounts->isEmpty()) {
            return ['amount' => $mark->usual_amount === null ? null : (float) $mark->usual_amount, 'about' => false];
        }

        $changes = $amounts->skip(1)->values()->filter(fn (float $amount, int $index): bool => abs($amount - $amounts[$index]) > 0.009)->count();
        $middle = (float) $amounts->median();
        $isSteady = $amounts->count() < 3
            || $changes <= ($amounts->count() - 1) / 2
            || $amounts->max() - $amounts->min() <= $middle * (float) config('recurring.steady_within');

        return $isSteady ? ['amount' => (float) $amounts->last(), 'about' => false] : ['amount' => round($middle, 2), 'about' => true];
    }

    /**
     * Nothing came for one whole extra turn (for daily items, the days set in config), counted from the
     * last time the user said it is still running.
     *
     * @param  Collection<int, Entry>  $entries
     */
    public function isQuiet(RecurringMark $mark, Collection $entries): bool
    {
        $timing = $mark->timing();
        if ($mark->isStopped() || ! $timing->isFixed()) {
            return false;
        }

        if ($timing->isCounted()) {
            $since = collect([$entries->last()['date'] ?? $mark->created_at?->copy()->startOfDay(), $mark->asked_on])->filter()->max();

            return $since !== null && $since->lt(today()->subDays((int) config('recurring.daily_quiet_days')));
        }

        $next = $this->nextDate($mark, $entries);

        return $next !== null && $timing->after($next)->lte(today());
    }

    /**
     * Everything due in the next month, by date. A weekly item is there once for each week.
     *
     * @return array{rows: Collection<int, DueRow>, to_pay: float, to_receive: float, quiet: Collection<int, RecurringMark>, unknown: Collection<int, RecurringMark>, until: CarbonInterface}
     */
    public function list(int $userId): array
    {
        $until = today()->addMonthsNoOverflow((int) config('recurring.coming_up_months'));
        $rows = collect();
        $quiet = collect();
        $unknown = collect();

        foreach (RecurringMark::BOOKS as $book) {
            $marks = $this->entries->marks($userId, $book);
            $tracked = $marks->where('status', RecurringMark::TRACKED);
            if ($tracked->isEmpty()) {
                continue;
            }
            $byMark = $this->entries->byMark($this->entries->load($userId, $book), $marks);

            foreach ($tracked as $mark) {
                $entries = $byMark[$mark->id] ?? collect();
                if ($this->isQuiet($mark, $entries)) {
                    $quiet->push($mark);
                } elseif ($mark->timing()->isCounted()) {
                    continue;
                } elseif ($this->nextDate($mark, $entries) === null) {
                    $unknown->push($mark);
                } else {
                    $rows = $rows->concat($this->rowsFor($mark, $entries, $until));
                }
            }
        }

        $rows = $rows->concat($this->monthlyPayments($userId, $until))
            ->sort(fn (array $a, array $b): int => [$a['date']->toDateString(), $a['name']] <=> [$b['date']->toDateString(), $b['name']])
            ->values();

        return [
            'rows' => $rows,
            'to_pay' => round((float) $rows->where('incoming', false)->sum('amount'), 2),
            'to_receive' => round((float) $rows->where('incoming', true)->sum('amount'), 2),
            'quiet' => $quiet,
            'unknown' => $unknown,
            'until' => $until,
        ];
    }

    /**
     * The Add form filled in for this item. Nothing is added until the user saves it.
     */
    public static function addUrl(RecurringMark $mark): string
    {
        return route(self::ADD_ROUTES[$mark->book], ['recurring' => $mark->id]);
    }

    /**
     * A late date, then every turn from today until the end of the list.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, DueRow>
     */
    private function rowsFor(RecurringMark $mark, Collection $entries, CarbonInterface $until): Collection
    {
        $next = $this->nextDate($mark, $entries);
        $day = $this->firstDue($mark, $entries)[1];
        $expected = $this->expectedAmount($mark, $entries);

        $dates = collect();
        for ($turn = 0, $date = $next; $date->lte($until) && $turn < 500; $date = $mark->timing()->after($next, ++$turn, $day)) {
            if ($turn === 0 || $date->gte(today())) {
                $dates->push($date);
            }
        }

        return $dates->map(fn (CarbonInterface $date): array => [
            'date' => $date,
            'name' => $mark->name,
            'kind' => self::KINDS[$mark->book],
            'amount' => $expected['amount'],
            'about' => $expected['about'],
            'incoming' => $mark->book === 'income',
            'url' => route('recurring.show', $mark),
            'add_url' => self::addUrl($mark),
            'add_label' => $mark->book === 'income' ? 'Got it' : 'Add',
        ]);
    }

    /**
     * Monthly payments of open credits and debts.
     *
     * @return Collection<int, DueRow>
     */
    private function monthlyPayments(int $userId, CarbonInterface $until): Collection
    {
        return CreditDebt::query()
            ->where('user_id', $userId)
            ->whereNotNull('monthly_amount')
            ->with(['friend', 'payments'])
            ->get()
            ->toBase()
            ->map(function (CreditDebt $item) use ($until): ?array {
                $date = $item->nextMonthlyDate();
                if ($date === null || $date->gt($until)) {
                    return null;
                }
                $isDebt = $item->type === 'debt';
                $url = route('friends.show', $item->friend_id).'#entry-'.$item->type.'-'.$item->id;

                return [
                    'date' => $date,
                    'name' => ($item->friend?->name ?? 'Friend').($item->description ? ': '.$item->description : ''),
                    'kind' => $isDebt ? 'Monthly debt, to receive' : 'Monthly credit payment',
                    'amount' => round(min((float) $item->monthly_amount, $item->remaining()), 2),
                    'about' => false,
                    'incoming' => $isDebt,
                    'url' => $url,
                    'add_url' => $url,
                    'add_label' => 'Open',
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * The next date before "Still running" is looked at, with the day of the month to aim for.
     *
     * @param  Collection<int, Entry>  $entries
     * @return array{0: CarbonInterface, 1: int}|null
     */
    private function firstDue(RecurringMark $mark, Collection $entries): ?array
    {
        if ($mark->timing()->isCounted() || $mark->isStopped()) {
            return null;
        }

        $last = $entries->last()['date'] ?? null;

        // A date set by the user holds until an entry comes after it was set
        if ($mark->next_date && ($last === null || ($mark->next_date_after && $last->lte($mark->next_date_after)))) {
            return [$mark->next_date->copy(), $mark->next_date->day];
        }
        if ($last === null) {
            return null;
        }

        $day = $this->usualDay($entries);

        return [$mark->timing()->after($last, 1, $day), $day];
    }

    /**
     * The day of the month to aim for. After 31 Jan and 28 Feb the next one is 31 Mar, not 28 Mar.
     *
     * @param  Collection<int, Entry>  $entries
     */
    private function usualDay(Collection $entries): int
    {
        $isMonthEnd = fn (CarbonInterface $date): bool => $date->day === $date->daysInMonth;
        $last = $entries->last()['date'];

        return $isMonthEnd($last)
            ? (int) $entries->take(-4)->pluck('date')->filter($isMonthEnd)->max(fn (CarbonInterface $date): int => $date->day)
            : $last->day;
    }
}
