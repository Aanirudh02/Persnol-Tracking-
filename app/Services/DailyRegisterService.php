<?php

namespace App\Services;

use App\Models\DailyBalance;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PaymentWallet;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;

class DailyRegisterService
{
    /**
     * Per-request memo of each month's starting balances, keyed by "userId|Y-m|categories".
     *
     * @var array<string, array<string, float>>
     */
    private array $monthStartBalances = [];

    /**
     * Per-request memo of the first date anything can affect a user's register.
     *
     * @var array<int, ?string>
     */
    private array $earliestActivityDates = [];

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

        // 2. Balances carried in from the previous day, computed continuously from the first record
        $wallets = PaymentWallet::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('payment_method');

        $runningCategoryBalances = $this->monthStartBalances($user, $startOfMonth, $activeCategories);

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
            ->where('is_unlogged', false) // forgotten long ago: kept in its own list, never moves past balances
            ->whereDate('date', '>=', $startOfMonth->toDateString())
            ->whereDate('date', '<=', $maxHistoryDate->toDateString())
            ->with('category')
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $expensesByDateAndMethod = [];
        $expenseDetailsByDateAndMethod = [];
        foreach ($monthExpenses as $exp) {
            $d = Carbon::parse($exp->date)->toDateString();
            $breakdown = $exp->paymentBreakdownAmounts();

            foreach ($breakdown as $method => $amount) {
                $amount = (float) $amount;
                $expensesByDateAndMethod[$d][$method] = ($expensesByDateAndMethod[$d][$method] ?? 0.0) + $amount;
                $expenseDetailsByDateAndMethod[$d][$method][] = [
                    'id' => $exp->id,
                    'description' => $exp->description ?: 'Expense',
                    'amount' => $amount,
                    'category' => $exp->category?->name ?? 'General',
                    'time' => $exp->time ? substr($exp->time, 0, 5) : null,
                    'notes' => $exp->notes,
                    'is_closed' => (bool) $exp->is_closed,
                ];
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
                $inflow = (float) ($incomesByDateAndMethod[$dStr][$cat] ?? 0.0);
                $separateInflow = (float) ($separateIncomesByDateAndMethod[$dStr][$cat] ?? 0.0);
                $outflow = (float) ($expensesByDateAndMethod[$dStr][$cat] ?? 0.0);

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

                if (! $isManualOpening && $asOf && $dStr === $asOf && ! $this->hasSavedClosingBefore($user->id, $cat, Carbon::parse($asOf)->startOfMonth()->toDateString())) {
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
     * Each category's balance carried into the first day of a month: the previous
     * month's last carry-forward. Before the first record everything starts at zero
     * (a wallet's opening balance is applied on its "as of" day).
     *
     * @param  array<string>  $activeCategories
     * @return array<string, float>
     */
    private function monthStartBalances(User $user, Carbon $startOfMonth, array $activeCategories): array
    {
        $key = $user->id.'|'.$startOfMonth->format('Y-m').'|'.implode(',', $activeCategories);
        if (isset($this->monthStartBalances[$key])) {
            return $this->monthStartBalances[$key];
        }

        $earliest = $this->earliestActivityDate($user->id);
        if ($earliest === null || $earliest >= $startOfMonth->toDateString()) {
            return $this->monthStartBalances[$key] = array_fill_keys($activeCategories, 0.0);
        }

        $previousMonthStart = $startOfMonth->copy()->subMonthNoOverflow()->startOfMonth();
        $previousMonthEnd = $previousMonthStart->copy()->endOfMonth();
        $previousMonth = $this->computeDailyRegisterForMonth($user, $previousMonthStart, $previousMonthEnd, $activeCategories, $previousMonthEnd);

        $balances = [];
        foreach ($activeCategories as $cat) {
            $balances[$cat] = (float) ($previousMonth['runningBalances'][$cat] ?? 0.0);
        }

        return $this->monthStartBalances[$key] = $balances;
    }

    /**
     * First date that can move a user's register: their first income, expense,
     * saved register day or wallet opening.
     */
    private function earliestActivityDate(int $userId): ?string
    {
        if (array_key_exists($userId, $this->earliestActivityDates)) {
            return $this->earliestActivityDates[$userId];
        }

        $walletDates = PaymentWallet::query()
            ->where('user_id', $userId)
            ->get()
            ->map(fn (PaymentWallet $wallet): ?string => $wallet->opening_as_of
                ? Carbon::parse($wallet->opening_as_of)->toDateString()
                : $wallet->created_at?->toDateString());

        $earliest = collect([
            Income::query()->where('user_id', $userId)->min('date'),
            Expense::query()->where('user_id', $userId)->whereNull('parent_id')->min('date'),
            DailyBalance::query()->where('user_id', $userId)->min('record_date'),
        ])->merge($walletDates)
            ->filter()
            ->map(fn (string $date): string => substr($date, 0, 10))
            ->min();

        return $this->earliestActivityDates[$userId] = $earliest;
    }

    /**
     * Whether a saved register day before the given date already holds a closing for this
     * category; then a wallet's opening balance no longer resets the running balance.
     */
    private function hasSavedClosingBefore(int $userId, string $category, string $beforeDate): bool
    {
        return DailyBalance::query()
            ->where('user_id', $userId)
            ->whereDate('record_date', '<', $beforeDate)
            ->get(['categories_data'])
            ->contains(fn (DailyBalance $balance): bool => isset($balance->categories_data[$category]['closing']));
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
