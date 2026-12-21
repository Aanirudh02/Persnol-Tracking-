<?php

namespace App\Services;

use App\Models\DailyBalance;
use App\Models\EntryPayment;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MoneyBack;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;

class DailyRegisterService
{
    /**
     * From this month on, a month opens at the previous day's carry-forward. Earlier
     * months keep opening at the last saved register day's closing, as they always did.
     */
    public const CARRY_FROM_PREVIOUS_DAY_SINCE = '2026-12-01';

    /**
     * Per-request memo of month-end carry-forwards, keyed by "userId|Y-m|categories".
     *
     * @var array<string, array<string, float>>
     */
    private array $monthEndBalances = [];

    public function __construct(
        private readonly OptionsService $options
    ) {}

    /**
     * Get active tracked payment categories for daily cash register.
     *
     * @return array<string>
     */
    public function getActiveCategories(int $userId): array
    {
        $allPaymentMethods = $this->options->for('payment_method', $userId);
        $allMethodNames = $allPaymentMethods->pluck('name')->all();
        if (empty($allMethodNames)) {
            $allMethodNames = ['Cash', 'UPI', 'Card', 'Bank Transfer', 'Other'];
        }

        $activeCategories = Setting::getVal('daily_register_categories', ['Cash', 'UPI']);
        if (! is_array($activeCategories) || empty($activeCategories)) {
            $activeCategories = ['Cash', 'UPI'];
        }

        $activeCategories = array_values(array_intersect($activeCategories, $allMethodNames));

        return empty($activeCategories) ? ['Cash', 'UPI'] : $activeCategories;
    }

    /**
     * Compute the full daily cash register sequence for a month.
     *
     * @param  array<string>  $activeCategories
     * @return array{
     *     days: array<string, array<string, mixed>>,
     *     selectedDayData: ?array<string, mixed>,
     *     totMonthInflow: float,
     *     totMonthOutflow: float,
     *     totMonthAdjustment: float,
     *     runningBalances: array<string, float>
     * }
     */
    public function computeDailyRegisterForMonth(
        User $user,
        Carbon $startOfMonth,
        Carbon $maxHistoryDate,
        array $activeCategories,
        Carbon $selectedDate
    ): array {
        $todayStr = Carbon::today()->toDateString();
        $selectedDateStr = $selectedDate->toDateString();

        // 1. Saved Daily Balances for this month
        $savedBalances = DailyBalance::query()
            ->where('user_id', $user->id)
            ->whereDate('record_date', '>=', $startOfMonth->toDateString())
            ->whereDate('record_date', '<=', $maxHistoryDate->toDateString())
            ->get()
            ->keyBy(fn ($b) => $b->record_date->toDateString());

        // 2. Initial baseline opening balance prior to this month
        $lastPriorBalance = DailyBalance::query()
            ->where('user_id', $user->id)
            ->where('record_date', '<', $startOfMonth->toDateString())
            ->orderByDesc('record_date')
            ->first();

        $wallets = PaymentWallet::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('payment_method');

        // Setup running balances at start of month
        $runningCategoryBalances = [];
        foreach ($activeCategories as $cat) {
            if ($lastPriorBalance && isset($lastPriorBalance->categories_data[$cat]['closing'])) {
                $runningCategoryBalances[$cat] = (float) $lastPriorBalance->categories_data[$cat]['closing'];
            } elseif ($wallets->has($cat)) {
                $wallet = $wallets->get($cat);
                $asOf = $wallet->opening_as_of ? Carbon::parse($wallet->opening_as_of)->toDateString() : ($wallet->created_at ? $wallet->created_at->toDateString() : null);

                // If wallet was established AFTER the start of this month, do NOT apply it on day 1
                if ($asOf && $asOf > $startOfMonth->toDateString()) {
                    $runningCategoryBalances[$cat] = 0.0;
                } else {
                    $runningCategoryBalances[$cat] = (float) $wallet->opening_balance;
                }
            } else {
                $runningCategoryBalances[$cat] = 0.0;
            }
        }

        if ($startOfMonth->toDateString() >= self::CARRY_FROM_PREVIOUS_DAY_SINCE) {
            $runningCategoryBalances = $this->previousMonthEndBalances($user, $startOfMonth, $activeCategories);
        }

        // 3. Fetch Incomes & Expenses for the month
        $monthIncomes = Income::query()
            ->where('user_id', $user->id)
            ->whereDate('date', '>=', $startOfMonth->toDateString())
            ->whereDate('date', '<=', $maxHistoryDate->toDateString())
            ->with('category')
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $incomesByDateAndMethod = [];
        $separateIncomesByDateAndMethod = [];
        $incomeDetailsByDateAndMethod = [];
        foreach ($monthIncomes as $inc) {
            $d = Carbon::parse($inc->date)->toDateString();
            $method = $inc->payment_method ?: 'Cash';
            $incomesByDateAndMethod[$d][$method] = ($incomesByDateAndMethod[$d][$method] ?? 0.0) + (float) $inc->amount;
            // "Keep separate" income shows on its own day but is not carried into the next day's opening
            if ($inc->keep_separate) {
                $separateIncomesByDateAndMethod[$d][$method] = ($separateIncomesByDateAndMethod[$d][$method] ?? 0.0) + (float) $inc->amount;
            }
            $incomeDetailsByDateAndMethod[$d][$method][] = [
                'id' => $inc->id,
                'source' => $inc->source ?: 'Income',
                'amount' => (float) $inc->amount,
                'category' => $inc->category?->name ?? 'General',
                'time' => $inc->time ? substr($inc->time, 0, 5) : null,
                'notes' => $inc->notes,
                'keep_separate' => (bool) $inc->keep_separate,
            ];
        }

        $monthExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->where(fn ($q) => $q->whereNull('paid_by_type')->orWhere('paid_by_type', '!=', 'friend')) // friend paid the whole bill: nothing left your wallet
            ->inLiveCategory() // an archived category counts like a deleted one, as in the wallet
            ->where('is_unlogged', false) // forgotten long ago: kept in its own list, never moves past balances
            ->whereDate('date', '>=', $startOfMonth->toDateString())
            ->whereDate('date', '<=', $maxHistoryDate->toDateString())
            ->with('category')
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $expensesByDateAndMethod = [];
        $expenseDetailsByDateAndMethod = [];
        // Phase 2.5b: change and money back, kept apart so statements can tell them from income and expense
        $moneyBackInByDateAndMethod = [];
        $moneyBackOutByDateAndMethod = [];
        foreach ($monthExpenses as $exp) {
            $d = Carbon::parse($exp->date)->toDateString();
            $breakdown = $exp->paymentBreakdownAmounts();
            $change = $exp->changeReceived();
            $changeSameWay = $change > 0 && $exp->changeCameBackTheSameWay();
            $changeMethod = $change > 0 ? $exp->changeBackMethod() : null;
            $extraGivenOn = ($change > 0 && ! $changeSameWay) ? array_key_first($breakdown) : null;

            foreach ($breakdown as $method => $amount) {
                $amount = (float) $amount;
                $description = ($exp->description ?: 'Expense').($exp->is_approximate ? ' (approx)' : '');
                $gave = null;

                if ($changeSameWay && $method === $changeMethod) {
                    // Gave more, got change back the same way: only the real cost left this method
                    $gave = $amount + $change;
                    $description .= ' (gave ₹'.number_format($gave, 2).', change ₹'.number_format($change, 2).')';
                }

                $expensesByDateAndMethod[$d][$method] = ($expensesByDateAndMethod[$d][$method] ?? 0.0) + $amount;
                $expenseDetailsByDateAndMethod[$d][$method][] = [
                    'id' => $exp->id,
                    'description' => $description,
                    'amount' => $amount,
                    'category' => $exp->category?->name ?? 'General',
                    'time' => $exp->time ? substr($exp->time, 0, 5) : null,
                    'notes' => $exp->notes,
                    'is_closed' => (bool) $exp->is_closed,
                    'gave' => $gave,
                    'change' => $gave !== null ? $change : null,
                ];

                if ($method === $extraGivenOn) {
                    // Change came back another way: the extra given leaves this method …
                    $moneyBackOutByDateAndMethod[$d][$method] = ($moneyBackOutByDateAndMethod[$d][$method] ?? 0.0) + $change;
                    $expenseDetailsByDateAndMethod[$d][$method][] = [
                        'id' => $exp->id,
                        'description' => 'Extra given for change: '.($exp->description ?: 'Expense').' (change back by '.$changeMethod.')',
                        'amount' => $change,
                        'category' => 'Change',
                        'time' => $exp->time ? substr($exp->time, 0, 5) : null,
                        'notes' => null,
                        'is_closed' => false,
                        'kind' => 'change',
                    ];
                }
            }

            if ($extraGivenOn !== null) {
                // … and comes back in by the change method
                $moneyBackInByDateAndMethod[$d][$changeMethod] = ($moneyBackInByDateAndMethod[$d][$changeMethod] ?? 0.0) + $change;
                $incomeDetailsByDateAndMethod[$d][$changeMethod][] = [
                    'id' => $exp->id,
                    'source' => 'Change: '.($exp->description ?: 'Expense').' (paid by '.$extraGivenOn.')',
                    'amount' => $change,
                    'category' => 'Change',
                    'time' => $exp->time ? substr($exp->time, 0, 5) : null,
                    'notes' => null,
                    'keep_separate' => false,
                    'kind' => 'change',
                ];
            }
        }

        // Given back on an income is money out; refund and paid back on an expense are money in, on their own date
        $monthMoneyBacks = MoneyBack::query()
            ->where('user_id', $user->id)
            ->whereDate('date', '>=', $startOfMonth->toDateString())
            ->whereDate('date', '<=', $maxHistoryDate->toDateString())
            ->where(fn ($q) => $q->whereHas('income')->orWhereHas('expense'))
            ->with(['income', 'expense'])
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        foreach ($monthMoneyBacks as $moneyBack) {
            $d = $moneyBack->date->toDateString();
            $method = $moneyBack->payment_method ?: 'Cash';
            $about = $moneyBack->isMoneyOut()
                ? ($moneyBack->income?->source ?: 'Income')
                : ($moneyBack->expense?->description ?: 'Expense');
            $label = $moneyBack->kindLabel().': '.$about.($moneyBack->person ? ' ('.$moneyBack->person.')' : '');
            $time = $moneyBack->time;

            if ($moneyBack->isMoneyOut()) {
                $moneyBackOutByDateAndMethod[$d][$method] = ($moneyBackOutByDateAndMethod[$d][$method] ?? 0.0) + (float) $moneyBack->amount;
                $expenseDetailsByDateAndMethod[$d][$method][] = [
                    'id' => $moneyBack->id,
                    'description' => $label,
                    'amount' => (float) $moneyBack->amount,
                    'category' => $moneyBack->kindLabel(),
                    'time' => $time,
                    'notes' => $moneyBack->note,
                    'is_closed' => false,
                    'kind' => $moneyBack->kind,
                ];
            } else {
                $moneyBackInByDateAndMethod[$d][$method] = ($moneyBackInByDateAndMethod[$d][$method] ?? 0.0) + (float) $moneyBack->amount;
                $incomeDetailsByDateAndMethod[$d][$method][] = [
                    'id' => $moneyBack->id,
                    'source' => $label,
                    'amount' => (float) $moneyBack->amount,
                    'category' => $moneyBack->kindLabel(),
                    'time' => $time,
                    'notes' => $moneyBack->note,
                    'keep_separate' => false,
                    'kind' => $moneyBack->kind,
                ];
            }
        }

        // Split payments the user added to the register: neither income nor expense, on their own day
        $monthSplitPayments = EntryPayment::query()
            ->where('user_id', $user->id)
            ->where('in_register', true)
            ->whereDate('paid_on', '>=', $startOfMonth->toDateString())
            ->whereDate('paid_on', '<=', $maxHistoryDate->toDateString())
            ->with('friendSplit.friend')
            ->orderBy('id', 'desc')
            ->get();

        foreach ($monthSplitPayments as $payment) {
            $d = $payment->paid_on->toDateString();
            $method = $payment->payment_method ?: 'Cash';
            $amount = abs((float) $payment->amount);
            $line = [
                'id' => $payment->id,
                'amount' => $amount,
                'category' => 'Split payment',
                'time' => null,
                'notes' => $payment->notes,
                'kind' => 'split_payment',
            ];

            if ($payment->isMoneyIn()) {
                $moneyBackInByDateAndMethod[$d][$method] = ($moneyBackInByDateAndMethod[$d][$method] ?? 0.0) + $amount;
                $incomeDetailsByDateAndMethod[$d][$method][] = $line + ['source' => $payment->registerLabel(), 'keep_separate' => false];
            } else {
                $moneyBackOutByDateAndMethod[$d][$method] = ($moneyBackOutByDateAndMethod[$d][$method] ?? 0.0) + $amount;
                $expenseDetailsByDateAndMethod[$d][$method][] = $line + ['description' => $payment->registerLabel(), 'is_closed' => false];
            }
        }

        // The user's part of personal expenses saved as an adjustment: left the money, but is not an expense
        $adjustments = PersonalExpense::query()
            ->adjustingRegister($user->id)
            ->whereDate('date', '>=', $startOfMonth->toDateString())
            ->whereDate('date', '<=', $maxHistoryDate->toDateString())
            ->with('category')
            ->orderBy('id', 'desc')
            ->get();

        foreach ($adjustments as $personal) {
            $d = $personal->date->toDateString();
            $label = 'Adjustment: '.($personal->description ?: ($personal->category?->name ?? 'Personal expense')).($personal->is_approximate ? ' (approx)' : '');
            foreach ($personal->myPartByMethod() as $method => $part) {
                $line = [
                    'id' => $personal->id,
                    'amount' => abs($part),
                    'category' => 'Personal expense',
                    'time' => $personal->time ? substr($personal->time, 0, 5) : null,
                    'notes' => $personal->payers->isEmpty() ? null : 'My part of ₹'.number_format($personal->totalAmount(), 2),
                    'kind' => 'adjustment',
                ];
                if ($part < 0) {
                    $moneyBackInByDateAndMethod[$d][$method] = ($moneyBackInByDateAndMethod[$d][$method] ?? 0.0) + abs($part);
                    $incomeDetailsByDateAndMethod[$d][$method][] = $line + ['source' => $label, 'keep_separate' => false];
                } else {
                    $moneyBackOutByDateAndMethod[$d][$method] = ($moneyBackOutByDateAndMethod[$d][$method] ?? 0.0) + $part;
                    $expenseDetailsByDateAndMethod[$d][$method][] = $line + ['description' => $label, 'is_closed' => false];
                }
            }
        }

        // 4. Build sequence day by day
        $days = [];
        $cursor = $startOfMonth->copy();
        $selectedDayData = null;

        $totMonthInflow = 0.0;
        $totMonthOutflow = 0.0;
        $totMonthAdjustment = 0.0;

        while ($cursor->lte($maxHistoryDate)) {
            $dStr = $cursor->toDateString();
            $saved = $savedBalances->get($dStr);
            $catData = $saved?->categories_data ?? [];

            $dayCategories = [];
            $totalOpening = 0.0;
            $totalInflow = 0.0;
            $totalOutflow = 0.0;
            $totalAdjustment = 0.0;
            $totalClosing = 0.0;
            $totalSeparateInflow = 0.0;
            $totalCarryForward = 0.0;
            $dayAllIncomes = [];
            $dayAllExpenses = [];

            foreach ($activeCategories as $cat) {
                $moneyBackIn = (float) ($moneyBackInByDateAndMethod[$dStr][$cat] ?? 0.0);
                $moneyBackOut = (float) ($moneyBackOutByDateAndMethod[$dStr][$cat] ?? 0.0);
                $inflow = (float) ($incomesByDateAndMethod[$dStr][$cat] ?? 0.0) + $moneyBackIn;
                $separateInflow = (float) ($separateIncomesByDateAndMethod[$dStr][$cat] ?? 0.0);
                $outflow = (float) ($expensesByDateAndMethod[$dStr][$cat] ?? 0.0) + $moneyBackOut;

                $catIncomes = $incomeDetailsByDateAndMethod[$dStr][$cat] ?? [];
                $catExpenses = $expenseDetailsByDateAndMethod[$dStr][$cat] ?? [];

                $dayAllIncomes = array_merge($dayAllIncomes, $catIncomes);
                $dayAllExpenses = array_merge($dayAllExpenses, $catExpenses);

                $catSaved = $catData[$cat] ?? null;
                $isManualOpening = ! empty($catSaved['is_opening_manual']);
                $isManualClosing = ! empty($catSaved['is_closing_manual']);

                // If this day reaches the wallet's opening_as_of date, and there was no prior month closing balance
                $wallet = $wallets->get($cat);
                $asOf = $wallet?->opening_as_of ? Carbon::parse($wallet->opening_as_of)->toDateString() : ($wallet?->created_at ? $wallet->created_at->toDateString() : null);

                if (! $isManualOpening && $asOf && $dStr === $asOf && ! ($lastPriorBalance && isset($lastPriorBalance->categories_data[$cat]['closing']))) {
                    $runningCategoryBalances[$cat] = (float) $wallet->opening_balance;
                }

                $automaticOpening = (float) ($runningCategoryBalances[$cat] ?? 0.0);
                $opening = $isManualOpening ? (float) $catSaved['opening'] : $automaticOpening;

                $adjustment = (float) ($catSaved['adjustment'] ?? 0.0);

                // Closing is mathematically Opening + Inflow - Outflow + Adjustment.
                // Dynamic inflows and outflows must ALWAYS flow into closing (especially for today and whenever transactions exist).
                $closing = ($dStr === $todayStr || ($inflow > 0 || $outflow > 0) || ! $isManualClosing)
                    ? ($opening + $inflow - $outflow + $adjustment)
                    : (float) $catSaved['closing'];
                $carryForward = $closing - $separateInflow;

                $dayCategories[$cat] = [
                    'name' => $cat,
                    'opening' => round($opening, 2),
                    'automatic_opening' => round($automaticOpening, 2),
                    'inflow' => round($inflow, 2),
                    'outflow' => round($outflow, 2),
                    'adjustment' => round($adjustment, 2),
                    'adjustment_note' => $catSaved['adjustment_note'] ?? null,
                    'closing' => round($closing, 2),
                    'separate_inflow' => round($separateInflow, 2),
                    'carry_forward' => round($carryForward, 2),
                    'net_flow' => round($inflow - $outflow, 2),
                    'money_back_in' => round($moneyBackIn, 2),
                    'money_back_out' => round($moneyBackOut, 2),
                    'income_items' => $catIncomes,
                    'expense_items' => $catExpenses,
                    'is_opening_manual' => $isManualOpening,
                    'is_closing_manual' => $isManualClosing,
                ];

                $totalOpening += $opening;
                $totalInflow += $inflow;
                $totalOutflow += $outflow;
                $totalAdjustment += $adjustment;
                $totalClosing += $closing;
                $totalSeparateInflow += $separateInflow;
                $totalCarryForward += $carryForward;

                $runningCategoryBalances[$cat] = $carryForward;
            }

            // Fallback for legacy records
            if ($saved && empty($catData) && $saved->closing_balance > 0) {
                $totalOpening = (float) $saved->opening_balance;
                $totalAdjustment = (float) $saved->manual_adjustment;
                $totalClosing = (float) $saved->closing_balance;
                $totalCarryForward = $totalClosing - $totalSeparateInflow;
            }

            $dayEntry = [
                'date' => $cursor->copy(),
                'date_str' => $dStr,
                'is_today' => ($dStr === $todayStr),
                'is_selected' => ($dStr === $selectedDateStr),
                'categories' => $dayCategories,
                'total' => [
                    'opening' => round($totalOpening, 2),
                    'inflow' => round($totalInflow, 2),
                    'outflow' => round($totalOutflow, 2),
                    'adjustment' => round($totalAdjustment, 2),
                    'closing' => round($totalClosing, 2),
                    'separate_inflow' => round($totalSeparateInflow, 2),
                    'carry_forward' => round($totalCarryForward, 2),
                    'net_flow' => round($totalInflow - $totalOutflow, 2),
                    'income_items' => $dayAllIncomes,
                    'expense_items' => $dayAllExpenses,
                ],
                'notes' => $saved?->notes,
                'has_saved_record' => (bool) $saved,
            ];

            $days[$dStr] = $dayEntry;

            if ($dStr === $selectedDateStr) {
                $selectedDayData = $dayEntry;
            }

            $totMonthInflow += $totalInflow;
            $totMonthOutflow += $totalOutflow;
            $totMonthAdjustment += $totalAdjustment;

            $cursor->addDay();
        }

        return [
            'days' => $days,
            'selectedDayData' => $selectedDayData,
            'totMonthInflow' => round($totMonthInflow, 2),
            'totMonthOutflow' => round($totMonthOutflow, 2),
            'totMonthAdjustment' => round($totMonthAdjustment, 2),
            'runningBalances' => $runningCategoryBalances,
        ];
    }

    /**
     * Each category's carry-forward at the end of the month before the given one,
     * exactly as the register shows it for that month's last day.
     *
     * @param  array<string>  $activeCategories
     * @return array<string, float>
     */
    private function previousMonthEndBalances(User $user, Carbon $startOfMonth, array $activeCategories): array
    {
        $previousMonthStart = $startOfMonth->copy()->subMonthNoOverflow()->startOfMonth();
        $key = $user->id.'|'.$previousMonthStart->format('Y-m').'|'.implode(',', $activeCategories);

        if (! isset($this->monthEndBalances[$key])) {
            $previousMonthEnd = $previousMonthStart->copy()->endOfMonth();
            $previousMonth = $this->computeDailyRegisterForMonth($user, $previousMonthStart, $previousMonthEnd, $activeCategories, $previousMonthEnd);

            $balances = [];
            foreach ($activeCategories as $cat) {
                $balances[$cat] = (float) ($previousMonth['runningBalances'][$cat] ?? 0.0);
            }
            $this->monthEndBalances[$key] = $balances;
        }

        return $this->monthEndBalances[$key];
    }

    /**
     * Daily register days between two dates (inclusive), computed month by month.
     *
     * @return array{days: array<string, array<string, mixed>>, categories: array<string>}
     */
    public function computeRange(User $user, Carbon $from, Carbon $to): array
    {
        $categories = $this->getActiveCategories($user->id);
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();
        $days = [];

        $monthStart = $from->copy()->startOfMonth();
        while ($monthStart->lte($to)) {
            $monthEnd = $monthStart->copy()->endOfMonth();
            $calc = $this->computeDailyRegisterForMonth(
                $user,
                $monthStart->copy(),
                $monthEnd->lt($to) ? $monthEnd : $to->copy(),
                $categories,
                $from->copy()
            );

            foreach ($calc['days'] as $dateStr => $day) {
                if ($dateStr >= $fromStr && $dateStr <= $toStr) {
                    $days[$dateStr] = $day;
                }
            }

            $monthStart = $monthStart->copy()->addMonthNoOverflow()->startOfMonth();
        }

        return ['days' => $days, 'categories' => $categories];
    }

    /**
     * Get the daily cash register figures for a specific date.
     *
     * @return array<string, mixed>
     */
    public function getRegisterForDate(User $user, Carbon|string $date): array
    {
        $d = is_string($date) ? Carbon::parse($date) : $date->copy();
        $startOfMonth = $d->copy()->startOfMonth();
        $activeCategories = $this->getActiveCategories($user->id);

        $result = $this->computeDailyRegisterForMonth($user, $startOfMonth, $d->copy(), $activeCategories, $d);

        return $result['selectedDayData'] ?? [
            'date' => $d,
            'date_str' => $d->toDateString(),
            'is_today' => $d->isToday(),
            'categories' => [],
            'total' => [
                'opening' => 0.0,
                'inflow' => 0.0,
                'outflow' => 0.0,
                'adjustment' => 0.0,
                'closing' => 0.0,
                'separate_inflow' => 0.0,
                'carry_forward' => 0.0,
                'net_flow' => 0.0,
                'income_items' => [],
                'expense_items' => [],
            ],
            'notes' => null,
            'has_saved_record' => false,
        ];
    }
}
