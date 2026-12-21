<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\MoneyBack;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Fix old entries" (Phase 2.5b): converts money-back entries recorded the old way.
 *
 * - An income such as "Change" or "Friend returned money" becomes change on a purchase, or a
 *   refund / paid back on an expense.
 * - A voluntary expense that was really money handed back becomes "given back" on an income.
 *
 * Nothing is converted automatically: the user picks each pair. Every conversion keeps the
 * same date and payment method, so the Daily Cash Register closing stays the same (the preview
 * proves it), and it is backed up to audit_logs so it can be undone.
 */
class OldEntryFixService
{
    public const AUDIT_MODULE = 'old_entry_fix';

    public const MODE_CHANGE = 'change';

    public const MODE_PAID_BACK = 'paid_back';

    public const MODE_REFUND = 'refund';

    public const MODE_GIVEN_BACK = 'given_back';

    /** @var array<string, string> */
    public const MODE_LABELS = [
        self::MODE_CHANGE => 'Change received on this purchase',
        self::MODE_PAID_BACK => 'Paid back for this expense',
        self::MODE_REFUND => 'Refund on this expense',
        self::MODE_GIVEN_BACK => 'Given back from this income',
    ];

    /** Words in an income that suggest money coming back rather than earnings. */
    private const INCOME_HINTS = ['change', 'return', 'given back', 'refund', 'paid back', 'pay back', 'cashback back'];

    /** How far back a matching expense or income is looked for. */
    private const LOOKBACK_DAYS = 60;

    /**
     * Incomes named like change, returned money or a refund.
     *
     * @return Collection<int, Income>
     */
    public function candidateIncomes(int $userId): Collection
    {
        return Income::query()
            ->where('user_id', $userId)
            ->whereNull('credit_debt_id')
            ->where('keep_separate', false)
            ->with('category')
            ->orderByDesc('date')
            ->get()
            ->filter(function (Income $income): bool {
                $text = mb_strtolower(implode(' ', [$income->source, $income->description, $income->notes, $income->category?->name]));

                return collect(self::INCOME_HINTS)->contains(fn (string $hint): bool => str_contains($text, $hint));
            })
            ->values();
    }

    /**
     * Voluntary expenses that may really be money handed back from an income.
     *
     * @return Collection<int, Expense>
     */
    public function candidateExpenses(int $userId): Collection
    {
        return $this->registerExpenses($userId)
            ->where('is_voluntary', true)
            ->whereNull('credit_debt_id')
            ->with('category.parent')
            ->orderByDesc('date')
            ->get()
            ->reject(fn (Expense $expense): bool => $expense->hasPaymentBreakdown())
            ->values();
    }

    /**
     * Purchases an income could belong to: on or before its date, newest first.
     *
     * @return Collection<int, Expense>
     */
    public function targetExpensesFor(Income $income): Collection
    {
        return $this->registerExpenses($income->user_id)
            ->whereDate('date', '<=', $income->date->toDateString())
            ->whereDate('date', '>=', $income->date->copy()->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->with(['category.parent', 'moneyBacks'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(60)
            ->get();
    }

    /**
     * Incomes a voluntary expense could have been handed back from.
     *
     * @return Collection<int, Income>
     */
    public function targetIncomesFor(Expense $expense): Collection
    {
        return Income::query()
            ->where('user_id', $expense->user_id)
            ->whereDate('date', '<=', $expense->date->toDateString())
            ->whereDate('date', '>=', $expense->date->copy()->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->where('keep_separate', false)
            ->with('moneyBacks')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(60)
            ->get();
    }

    /**
     * What the conversion would do, worked out inside a transaction that is rolled back.
     *
     * @return array{mode: string, income: Income, expense: Expense, amount: float, date: string, methods: array<int, string>, before: array<string, float>, after: array<string, float>, closing_unchanged: bool, income_total_change: float, expense_total_change: float, lines: array<int, string>}
     */
    public function preview(string $mode, Income $income, Expense $expense): array
    {
        $this->assertConvertible($mode, $income, $expense);
        $date = $this->registerDate($mode, $income, $expense);
        $user = User::query()->findOrFail($income->user_id);
        $methods = array_values(array_unique([$income->payment_method ?: 'Cash', ...array_keys($expense->paymentBreakdownAmounts())]));

        $before = $this->closings($user, $date, $methods);
        DB::beginTransaction();
        try {
            $this->convert($mode, $income->fresh(), $expense->fresh());
            $after = $this->closings($user, $date, $methods);
        } finally {
            DB::rollBack();
        }

        $amount = $this->amountMoved($mode, $income, $expense);
        $closingUnchanged = collect($before)->every(fn (float $closing, string $key): bool => abs($closing - ($after[$key] ?? 0.0)) < 0.01);

        return [
            'mode' => $mode,
            'income' => $income,
            'expense' => $expense,
            'amount' => $amount,
            'date' => $date,
            'methods' => $methods,
            'before' => $before,
            'after' => $after,
            'closing_unchanged' => $closingUnchanged,
            'income_total_change' => -$amount,
            'expense_total_change' => -$amount,
            'lines' => $this->describe($mode, $income, $expense, $amount),
        ];
    }

    /**
     * Convert and back it up. Refuses when the register closing would change.
     */
    public function apply(string $mode, Income $income, Expense $expense): AuditLog
    {
        $preview = $this->preview($mode, $income, $expense);
        if (! $preview['closing_unchanged']) {
            throw ValidationException::withMessages(['mode' => 'This would change the cash register closing, so it was not converted.']);
        }

        return DB::transaction(fn (): AuditLog => $this->convert($mode, $income->fresh(), $expense->fresh()));
    }

    /**
     * Put a conversion back exactly as it was, if nothing changed since.
     */
    public function undo(AuditLog $log): void
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        if ($log->module !== self::AUDIT_MODULE || ! empty($new['undone_at'])) {
            throw ValidationException::withMessages(['log' => 'This fix was already undone.']);
        }

        DB::transaction(function () use ($log, $old, $new): void {
            $mode = $old['mode'];

            if ($mode === self::MODE_CHANGE) {
                $expense = Expense::query()->findOrFail($old['expense_id']);
                if (abs((float) $expense->amount - (float) $new['expense']['amount']) >= 0.01
                    || abs((float) $expense->change_received - (float) $new['expense']['change_received']) >= 0.01) {
                    throw ValidationException::withMessages(['log' => 'The purchase was edited after this fix, so it cannot be undone automatically.']);
                }
                $expense->update($old['expense']);
            } elseif (! empty($new['money_back_id'])) {
                MoneyBack::query()->whereKey($new['money_back_id'])->delete();
            }

            if ($mode === self::MODE_GIVEN_BACK) {
                Expense::withTrashed()->whereKey($old['expense_id'])->first()?->restore();
            } else {
                Income::withTrashed()->whereKey($old['income_id'])->first()?->restore();
            }

            foreach ($old['tallies'] ?? [] as $tally) {
                IncomeExpenseTally::query()->create(collect($tally)->only(['user_id', 'income_id', 'expense_id', 'allocated_amount', 'notes'])->all());
            }

            $log->update(['new_values' => [...$new, 'undone_at' => now()->toDateTimeString()]]);
            AuditService::log(self::AUDIT_MODULE, $log->record_id, 'undone', null, null, 'Undo: '.$log->reason);
        });
    }

    /**
     * Fixes that can still be undone, newest first.
     *
     * @return Collection<int, AuditLog>
     */
    public function recentFixes(int $userId): Collection
    {
        return AuditLog::query()
            ->where('module', self::AUDIT_MODULE)
            ->whereIn('action', ['converted', 'data_fix'])
            ->where(fn ($query) => $query->where('user_id', $userId)->orWhereNull('user_id'))
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }

    private function convert(string $mode, Income $income, Expense $expense): AuditLog
    {
        $amount = $this->amountMoved($mode, $income, $expense);
        $source = $mode === self::MODE_GIVEN_BACK ? $expense : $income;
        $tallies = ($source instanceof Income ? $source->tallies() : $source->incomeTallies())->get();
        $oldExpense = $expense->only(['amount', 'change_received', 'change_method']);
        $moneyBack = null;

        if ($mode === self::MODE_CHANGE) {
            $incomeMethod = $income->payment_method ?: 'Cash';
            $expense->update([
                'amount' => round((float) $expense->amount - $amount, 2),
                'change_received' => round($expense->changeReceived() + $amount, 2),
                'change_method' => $incomeMethod === ($expense->payment_method ?: 'Cash') ? null : $incomeMethod,
            ]);
        } elseif ($mode === self::MODE_GIVEN_BACK) {
            $moneyBack = MoneyBack::create([
                'user_id' => $income->user_id,
                'kind' => MoneyBack::KIND_GIVEN_BACK,
                'income_id' => $income->id,
                'amount' => $amount,
                'payment_method' => $expense->payment_method ?: 'Cash',
                'date' => $expense->date->toDateString(),
                'time' => $expense->time,
                'note' => 'From old expense #'.$expense->id.': '.$expense->description,
            ]);
        } else {
            $moneyBack = MoneyBack::create([
                'user_id' => $income->user_id,
                'kind' => $mode === self::MODE_REFUND ? MoneyBack::KIND_REFUND : MoneyBack::KIND_PAID_BACK,
                'expense_id' => $expense->id,
                'amount' => $amount,
                'payment_method' => $income->payment_method ?: 'Cash',
                'date' => $income->date->toDateString(),
                'time' => $income->time ? substr($income->time, 0, 5) : null,
                'note' => 'From old income #'.$income->id.': '.$income->source,
            ]);
        }

        // Tallies on the removed entry would keep counting, so they go too (backed up below)
        IncomeExpenseTally::query()->whereKey($tallies->modelKeys())->delete();
        $source->delete();

        return AuditLog::logChange(
            module: self::AUDIT_MODULE,
            recordId: $source->id,
            action: 'converted',
            oldValues: [
                'mode' => $mode,
                'income_id' => $income->id,
                'expense_id' => $expense->id,
                'expense' => $oldExpense,
                'tallies' => $tallies->map(fn (IncomeExpenseTally $tally): array => $tally->only(['user_id', 'income_id', 'expense_id', 'allocated_amount', 'notes']))->all(),
            ],
            newValues: [
                'money_back_id' => $moneyBack?->id,
                'expense' => $expense->fresh()->only(['amount', 'change_received', 'change_method']),
            ],
            reason: implode(' ', $this->describe($mode, $income, $expense, $amount)),
            userId: $income->user_id,
        );
    }

    private function assertConvertible(string $mode, Income $income, Expense $expense): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['mode' => $message]);

        if ($income->user_id !== $expense->user_id || ! array_key_exists($mode, self::MODE_LABELS)) {
            $fail('These entries cannot be converted together.');
        }
        if ($income->trashed() || $expense->trashed()) {
            $fail('One of these entries was already removed.');
        }
        if ($income->keep_separate || $income->credit_debt_id) {
            $fail('Separate incomes and incomes from Credits & Debts are not converted here.');
        }
        if (! $this->registerExpenses($expense->user_id)->whereKey($expense->id)->exists()) {
            $fail('Only expenses that are in the cash register (not archived, unlogged or paid fully by a friend) can be used.');
        }

        $amount = $this->amountMoved($mode, $income, $expense);
        $expenseTallied = $expense->totalTalliedAmount();

        match ($mode) {
            self::MODE_CHANGE => (function () use ($income, $expense, $amount, $expenseTallied, $fail): void {
                if (! $income->date->isSameDay($expense->date)) {
                    $fail('Change must be on the same day as the purchase. Use Paid back or Refund for a later day.');
                }
                if ($expense->hasPaymentBreakdown()) {
                    $fail('Pick one payment line of the purchase (an entry paid with one method).');
                }
                if ($amount >= (float) $expense->amount) {
                    $fail('The change must be less than what was paid on that line.');
                }
                $method = $income->payment_method ?: 'Cash';
                if ($expense->changeReceived() > 0 && $expense->changeBackMethod() !== $method) {
                    $fail('This purchase already has change that came back another way.');
                }
                if ($expenseTallied > $expense->netAmount() - $amount + 0.005) {
                    $fail('This purchase is tallied to more than its new cost. Remove a tally first.');
                }
            })(),
            self::MODE_PAID_BACK, self::MODE_REFUND => (function () use ($income, $expense, $amount, $expenseTallied, $fail): void {
                if ($income->date->lt($expense->date)) {
                    $fail('Money cannot come back before the expense date.');
                }
                if ($amount > $expense->netAmount() + 0.005) {
                    $fail('This is more than the expense\'s net cost (₹'.number_format($expense->netAmount(), 2).').');
                }
                if ($expenseTallied > $expense->netAmount() - $amount + 0.005) {
                    $fail('This expense is tallied to more than its new net cost. Remove a tally first.');
                }
            })(),
            self::MODE_GIVEN_BACK => (function () use ($income, $expense, $amount, $fail): void {
                if (! $expense->is_voluntary || $expense->hasPaymentBreakdown() || $expense->credit_debt_id) {
                    $fail('Only a voluntary expense paid with one method can become Given back.');
                }
                if ($expense->date->lt($income->date)) {
                    $fail('Money cannot be given back before the income date.');
                }
                if ($amount > $income->netAmount() + 0.005) {
                    $fail('This is more than the income kept (₹'.number_format($income->netAmount(), 2).').');
                }
                if ($income->talliedAmount() > $income->netAmount() - $amount + 0.005) {
                    $fail('This income is tallied to more than it would keep. Remove a tally first.');
                }
            })(),
        };
    }

    private function amountMoved(string $mode, Income $income, Expense $expense): float
    {
        return $mode === self::MODE_GIVEN_BACK ? $expense->totalAmount() : round((float) $income->amount, 2);
    }

    /**
     * The day whose register moves: the removed entry's own date.
     */
    private function registerDate(string $mode, Income $income, Expense $expense): string
    {
        return ($mode === self::MODE_GIVEN_BACK ? $expense->date : $income->date)->toDateString();
    }

    /**
     * Closing per payment method on the day, and the carry-forward up to today.
     *
     * @param  array<int, string>  $methods
     * @return array<string, float>
     */
    private function closings(User $user, string $date, array $methods): array
    {
        $register = app(DailyRegisterService::class);
        $day = $register->getRegisterForDate($user, Carbon::parse($date));
        $today = $register->getRegisterForDate($user, Carbon::today());
        $closings = [];
        foreach ($methods as $method) {
            if (isset($day['categories'][$method])) {
                $closings[$method.' on '.Carbon::parse($date)->format('d M')] = (float) $day['categories'][$method]['closing'];
                $closings[$method.' today'] = (float) ($today['categories'][$method]['carry_forward'] ?? 0.0);
            }
        }

        return $closings;
    }

    /**
     * @return array<int, string>
     */
    private function describe(string $mode, Income $income, Expense $expense, float $amount): array
    {
        $money = fn (float $value): string => '₹'.number_format($value, 2);

        return match ($mode) {
            self::MODE_CHANGE => [
                'Income #'.$income->id.' "'.$income->source.'" '.$money($amount).' is removed.',
                'Expense #'.$expense->id.' "'.$expense->description.'": '.($expense->payment_method ?: 'Cash').' gave '.$money((float) $expense->amount + $expense->changeReceived()).', change '.$money($expense->changeReceived() + $amount).' → cost '.$money((float) $expense->amount - $amount).'.',
            ],
            self::MODE_GIVEN_BACK => [
                'Expense #'.$expense->id.' "'.$expense->description.'" '.$money($amount).' is removed.',
                'Income #'.$income->id.' "'.$income->source.'" gets Given back '.$money($amount).' on '.$expense->date->format('d M Y').' → kept '.$money($income->netAmount() - $amount).'.',
            ],
            default => [
                'Income #'.$income->id.' "'.$income->source.'" '.$money($amount).' is removed.',
                'Expense #'.$expense->id.' "'.$expense->description.'" gets '.($mode === self::MODE_REFUND ? 'a refund' : 'paid back').' '.$money($amount).' on '.$income->date->format('d M Y').' → net '.$money($expense->netAmount() - $amount).'.',
            ],
        };
    }

    /**
     * Top-level expenses the cash register counts.
     *
     * @return Builder<Expense>
     */
    private function registerExpenses(int $userId): Builder
    {
        return Expense::query()
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->where(fn ($q) => $q->whereNull('paid_by_type')->orWhere('paid_by_type', '!=', 'friend'))
            ->where('is_unlogged', false)
            ->inLiveCategory();
    }
}
