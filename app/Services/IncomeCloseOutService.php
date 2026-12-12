<?php

namespace App\Services;

use App\Models\DailyBalance;
use App\Models\Income;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Income close-out (UI redesign part 4).
 *
 * An income with money left untallied is "open". It is "closed" when the user closes it
 * (outcome kept or unaccounted) or, while "Close income after" is on, once the period has
 * passed since its date: then it counts as closed "unaccounted" without anything being
 * written. Standalone incomes and incomes reopened once never auto-close.
 *
 * Closing never changes the Daily Cash Register. The only exception is the user's choice
 * to "add an adjustment" for an unaccounted leftover; reopening removes exactly that amount.
 */
class IncomeCloseOutService
{
    public const SETTING_KEY = 'income_close_after_days';

    public const PERIOD_CHOICES = [0, 30, 60, 90];

    public const STATE_OPEN = 'open';

    public const STATE_TALLIED = 'tallied';

    public const STATE_CLOSED = 'closed';

    public const ADJUSTMENT_NONE = 'none';

    public const ADJUSTMENT_LINK = 'link';

    public const ADJUSTMENT_ADD = 'add';

    public function __construct(private DailyRegisterService $registerService) {}

    /**
     * Days after its date an income closes by itself; 0 means Off.
     */
    public function periodDays(): int
    {
        $days = (int) Setting::getVal(self::SETTING_KEY, 0);

        return in_array($days, self::PERIOD_CHOICES, true) ? $days : 0;
    }

    public function savePeriodDays(int $days): void
    {
        Setting::setVal(self::SETTING_KEY, $days, 'integer', 'finance', 'Close income after (days, 0 = off)');
    }

    /**
     * Whether this income may close by itself once the period passes.
     */
    public function canAutoClose(Income $income): bool
    {
        return $income->reopened_at === null && $income->tally_mode !== 'separate';
    }

    /**
     * @return array{state: string, outcome: ?string, is_auto: bool, left: float, closes_on: ?Carbon, days_left: ?int}
     */
    public function stateOf(Income $income, ?int $periodDays = null): array
    {
        $periodDays ??= $this->periodDays();
        $left = round($income->untalliedAmount(), 2);
        $closesOn = $periodDays > 0 && $this->canAutoClose($income)
            ? $income->date->copy()->startOfDay()->addDays($periodDays)
            : null;

        $state = [
            'state' => self::STATE_OPEN,
            'outcome' => null,
            'is_auto' => false,
            'left' => $left,
            'closes_on' => $closesOn,
            'days_left' => null,
        ];

        if ($income->closed_at !== null) {
            return array_merge($state, ['state' => self::STATE_CLOSED, 'outcome' => $income->close_outcome, 'closes_on' => null]);
        }

        if ($left <= 0) {
            return array_merge($state, ['state' => self::STATE_TALLIED, 'closes_on' => null]);
        }

        if ($closesOn !== null && $closesOn->lte(Carbon::today())) {
            return array_merge($state, ['state' => self::STATE_CLOSED, 'outcome' => Income::OUTCOME_UNACCOUNTED, 'is_auto' => true]);
        }

        $state['days_left'] = $closesOn ? (int) Carbon::today()->diffInDays($closesOn) : null;

        return $state;
    }

    public function isClosed(Income $income): bool
    {
        return $this->stateOf($income)['state'] === self::STATE_CLOSED;
    }

    /**
     * Refuses a tally change while the income is closed.
     */
    public function assertOpenForTally(Income $income, string $field = 'expense_ids'): void
    {
        if ($this->isClosed($income)) {
            throw ValidationException::withMessages([
                $field => 'This income is closed. Reopen it to tally.',
            ]);
        }
    }

    /**
     * Closes an open (or auto-closed) income as kept or unaccounted.
     *
     * @param  array{outcome: string, note?: ?string, adjustment?: ?string, adjustment_date?: ?string}  $choice
     */
    public function close(Income $income, User $user, array $choice): Income
    {
        return DB::transaction(function () use ($income, $user, $choice): Income {
            $locked = Income::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($income->id);
            $state = $this->stateOf($locked);

            if ($state['state'] === self::STATE_TALLIED) {
                throw ValidationException::withMessages(['outcome' => 'This income is fully tallied; nothing is left to close.']);
            }
            if ($state['state'] === self::STATE_CLOSED && ! $state['is_auto']) {
                throw ValidationException::withMessages(['outcome' => 'This income is already closed. Reopen it first.']);
            }

            $outcome = $choice['outcome'];
            $adjustment = $outcome === Income::OUTCOME_UNACCOUNTED ? ($choice['adjustment'] ?? self::ADJUSTMENT_NONE) : self::ADJUSTMENT_NONE;
            $adjustmentDate = null;
            $adjustmentAmount = null;

            if ($adjustment === self::ADJUSTMENT_LINK) {
                $adjustmentDate = $this->linkableAdjustmentDate($user, $locked, (string) ($choice['adjustment_date'] ?? ''));
            } elseif ($adjustment === self::ADJUSTMENT_ADD) {
                $adjustmentDate = $this->addableAdjustmentDate((string) ($choice['adjustment_date'] ?? ''));
                $adjustmentAmount = -$state['left'];
                $this->changeRegisterAdjustment($user, $adjustmentDate, $locked->payment_method, $adjustmentAmount, $this->adjustmentNote($locked), false);
            }

            $before = $locked->only(['closed_at', 'close_outcome', 'close_adjustment_date', 'close_adjustment_amount']);
            $locked->update([
                'closed_at' => Carbon::now(),
                'close_outcome' => $outcome,
                'close_note' => filled($choice['note'] ?? null) ? trim((string) $choice['note']) : null,
                'close_adjustment_date' => $adjustmentDate,
                'close_adjustment_amount' => $adjustmentAmount,
            ]);

            AuditService::log('income', $locked->id, 'closed', $before, $locked->only(['closed_at', 'close_outcome', 'close_adjustment_date', 'close_adjustment_amount']), 'Income closed as '.$outcome);

            return $locked;
        });
    }

    /**
     * Reopens a closed income. It never auto-closes again; an adjustment its close added is removed.
     */
    public function reopen(Income $income, User $user): Income
    {
        return DB::transaction(function () use ($income, $user): Income {
            $locked = Income::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($income->id);

            if ($this->stateOf($locked)['state'] !== self::STATE_CLOSED) {
                throw ValidationException::withMessages(['outcome' => 'This income is not closed.']);
            }

            if ($locked->close_adjustment_amount !== null && $locked->close_adjustment_date !== null) {
                $this->changeRegisterAdjustment(
                    $user,
                    $locked->close_adjustment_date->toDateString(),
                    $locked->payment_method,
                    -(float) $locked->close_adjustment_amount,
                    $this->adjustmentNote($locked),
                    true
                );
            }

            $before = $locked->only(['closed_at', 'close_outcome', 'close_adjustment_date', 'close_adjustment_amount']);
            $locked->update([
                'closed_at' => null,
                'close_outcome' => null,
                'close_note' => null,
                'close_adjustment_date' => null,
                'close_adjustment_amount' => null,
                'reopened_at' => Carbon::now(),
            ]);

            AuditService::log('income', $locked->id, 'reopened', $before, ['reopened_at' => $locked->reopened_at?->toDateTimeString()], 'Income reopened');

            return $locked;
        });
    }

    /**
     * Register adjustments (money taken off) in this income's payment method that an
     * unaccounted leftover can be linked to, newest first.
     *
     * @return Collection<int, array{date: string, amount: float, note: ?string}>
     */
    public function linkableAdjustments(User $user, Income $income): Collection
    {
        return DailyBalance::query()
            ->where('user_id', $user->id)
            ->whereDate('record_date', '>=', $income->date->toDateString())
            ->orderByDesc('record_date')
            ->get()
            ->map(function (DailyBalance $day) use ($income): ?array {
                $category = ($day->categories_data ?? [])[$income->payment_method] ?? null;
                $amount = round((float) ($category['adjustment'] ?? 0), 2);

                return $amount < 0
                    ? ['date' => $day->record_date->toDateString(), 'amount' => $amount, 'note' => $category['adjustment_note'] ?? null]
                    : null;
            })
            ->filter()
            ->values();
    }

    /**
     * Earliest day an adjustment may be added. Before it, a new saved register day could
     * change how later months open (they open at the last saved day), so it is refused.
     */
    public function earliestAdjustmentDate(): string
    {
        return DailyRegisterService::CARRY_FROM_PREVIOUS_DAY_SINCE;
    }

    /**
     * Whether the register tracks this income's payment method at all.
     */
    public function registerTracks(User $user, Income $income): bool
    {
        return in_array($income->payment_method, $this->registerService->getActiveCategories($user->id), true);
    }

    private function linkableAdjustmentDate(User $user, Income $income, string $date): string
    {
        $found = $this->linkableAdjustments($user, $income)->firstWhere('date', $date);
        if ($found === null) {
            throw ValidationException::withMessages(['adjustment_date' => 'Pick a register adjustment in '.$income->payment_method.' to link to.']);
        }

        return $found['date'];
    }

    private function addableAdjustmentDate(string $date): string
    {
        $parsed = $date !== '' ? rescue(fn () => Carbon::parse($date), null, false) : Carbon::today();
        if ($parsed === null || $parsed->toDateString() < $this->earliestAdjustmentDate() || $parsed->isAfter(Carbon::today())) {
            throw ValidationException::withMessages([
                'adjustment_date' => 'Choose a day from '.Carbon::parse($this->earliestAdjustmentDate())->format('d M Y').' to today.',
            ]);
        }

        return $parsed->toDateString();
    }

    private function adjustmentNote(Income $income): string
    {
        return 'Unaccounted: '.$income->source.' (income #'.$income->id.')';
    }

    /**
     * Adds $delta to one payment method's adjustment on one register day, the same fields
     * the register's own "adjustment" box saves. Nothing else on that day changes.
     */
    private function changeRegisterAdjustment(User $user, string $date, string $method, float $delta, string $note, bool $removing): void
    {
        if (! in_array($method, $this->registerService->getActiveCategories($user->id), true)) {
            throw ValidationException::withMessages(['adjustment' => 'The Daily Cash Register does not track '.$method.'.']);
        }

        $record = DailyBalance::query()
            ->where('user_id', $user->id)
            ->whereDate('record_date', $date)
            ->lockForUpdate()
            ->first();
        $data = $record?->categories_data ?? [];

        if ($record !== null && $data === [] && (float) $record->closing_balance > 0) {
            throw ValidationException::withMessages(['adjustment_date' => 'That register day has an older saved total; choose another day.']);
        }

        $category = $data[$method] ?? null;
        if ($category === null) {
            $computed = $this->registerService->getRegisterForDate($user, $date)['categories'][$method] ?? [];
            $category = [
                'opening' => round((float) ($computed['automatic_opening'] ?? 0), 2),
                'adjustment' => 0.0,
                'adjustment_note' => null,
                'closing' => round((float) ($computed['closing'] ?? 0), 2),
                'is_opening_manual' => false,
                'is_closing_manual' => false,
            ];
        }

        if (! $removing && ! empty($category['is_closing_manual'])) {
            throw ValidationException::withMessages(['adjustment_date' => 'That day\'s '.$method.' closing was typed by hand, so an adjustment would not show. Choose another day.']);
        }

        $category['adjustment'] = round((float) ($category['adjustment'] ?? 0) + $delta, 2);
        $category['closing'] = round((float) ($category['closing'] ?? 0) + $delta, 2);
        $category['adjustment_note'] = $removing
            ? $this->withoutNote($category['adjustment_note'] ?? null, $note)
            : (filled($category['adjustment_note'] ?? null) ? $category['adjustment_note'].'; '.$note : $note);
        $data[$method] = $category;

        $record ??= new DailyBalance(['user_id' => $user->id, 'record_date' => $date]);
        $record->categories_data = $data;
        $record->opening_balance = round((float) collect($data)->sum(fn (array $cat): float => (float) ($cat['opening'] ?? 0)), 2);
        $record->manual_adjustment = round((float) collect($data)->sum(fn (array $cat): float => (float) ($cat['adjustment'] ?? 0)), 2);
        $record->closing_balance = round((float) collect($data)->sum(fn (array $cat): float => (float) ($cat['closing'] ?? 0)), 2);
        $record->save();
    }

    private function withoutNote(?string $notes, string $note): ?string
    {
        $remaining = collect(explode('; ', (string) $notes))
            ->reject(fn (string $part): bool => $part === $note || $part === '')
            ->implode('; ');

        return $remaining !== '' ? $remaining : null;
    }
}
