<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FinanceService
{
    public function canEdit(string $module, object $record): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        // Eloquent attributes are not PHP properties, so property_exists() never saw the lock
        if ((bool) ($record->is_locked ?? false)) {
            return false;
        }

        $key = match ($module) {
            'expense' => 'expense_edit_window_days',
            'income' => 'income_edit_window_days',
            'petrol' => 'petrol_edit_window_days',
            default => 'expense_edit_window_days',
        };

        $windowDays = (int) Setting::getVal($key, 7);
        if ($windowDays === 0) {
            return false;
        }

        return Carbon::parse($record->created_at)->addDays($windowDays)->isFuture();
    }

    /**
     * Income is what was kept and expenses what was spent, both after money back.
     *
     * @return array{total_income: float, income_back: float, total_expenses: float, voluntary_spend: float, net_savings: float, start: string, end: string}
     */
    public function getWeeklyStats(int $userId, ?string $date = null): array
    {
        $targetDate = $date ? Carbon::parse($date) : Carbon::today();
        $start = $targetDate->copy()->startOfWeek();
        $end = $targetDate->copy()->endOfWeek();

        $totalExpenses = $this->expenseBaseQuery($userId, $start->toDateString(), $end->toDateString())->netSum();

        ['amount' => $totalIncome, 'back' => $incomeBack] = Income::query()
            ->countedFor($userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->netAndBack();

        $voluntarySpend = Expense::query()
            ->voluntaryFor($userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->netSum();

        return [
            'total_income' => $totalIncome,
            'income_back' => $incomeBack,
            'total_expenses' => $totalExpenses,
            'voluntary_spend' => $voluntarySpend,
            'net_savings' => $totalIncome - $totalExpenses,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
        ];
    }

    /**
     * @return array{total_income: float, income_back: float, total_expenses: float, voluntary_spend: float, net_savings: float}
     */
    public function getMonthlyStats(int $userId, ?int $year = null, ?int $month = null): array
    {
        $year = $year ?? Carbon::today()->year;
        $month = $month ?? Carbon::today()->month;

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $totalExpenses = $this->expenseBaseQuery($userId, $start->toDateString(), $end->toDateString())->netSum();

        ['amount' => $totalIncome, 'back' => $incomeBack] = Income::query()
            ->countedFor($userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->netAndBack();

        $voluntarySpend = Expense::query()
            ->voluntaryFor($userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->netSum();

        return [
            'total_income' => $totalIncome,
            'income_back' => $incomeBack,
            'total_expenses' => $totalExpenses,
            'voluntary_spend' => $voluntarySpend,
            'net_savings' => $totalIncome - $totalExpenses,
        ];
    }

    /**
     * The normal expenses that count in totals. Which ones do is decided in CountsInTotals.
     *
     * @return Builder<Expense>
     */
    public function expenseBaseQuery(int $userId, ?string $from = null, ?string $to = null): Builder
    {
        $query = Expense::query()->countedFor($userId);

        if ($from && $to) {
            $query->whereBetween('expenses.date', [$from, $to]);
        }

        return $query;
    }

    /**
     * Normal expenses, with the personal ones if wanted, so that no expense is in both: the normal copy of a
     * personal expense counts once, under Personal, like in the All tab of the Finance Hub.
     *
     * @param  'countedFor'|'settledFor'|'voluntaryFor'  $scope
     * @return array{normal: Builder<Expense>, personal?: Builder<PersonalExpense>}
     */
    public function eachOnce(int $userId, bool $withPersonal, string $from, string $to, string $scope = 'countedFor'): array
    {
        $inDays = fn (Builder $query): Builder => $query->whereDate('date', '>=', $from)->whereDate('date', '<=', $to);
        $normal = $inDays(Expense::query()->{$scope}($userId));
        if (! $withPersonal) {
            return ['normal' => $normal];
        }

        return [
            'normal' => $normal->whereNotIn('expenses.id', PersonalExpense::query()->{$scope}($userId)->whereNotNull('expense_id')->select('expense_id')),
            'personal' => $inDays(PersonalExpense::query()->{$scope}($userId)),
        ];
    }

    /**
     * What the queries of eachOnce() come to, after refunds and money paid back ('back' is what was taken off).
     *
     * @param  array<string, Builder<Expense>|Builder<PersonalExpense>>  $queries
     * @return array{amount: float, back: float, count: int}
     */
    public function sumOf(array $queries): array
    {
        $totals = collect($queries)->map(fn (Builder $query): array => (clone $query)->netAndBack());

        return [
            'amount' => round((float) $totals->sum('amount'), 2),
            'back' => round((float) $totals->sum('back'), 2),
            'count' => (int) collect($queries)->sum(fn (Builder $query): int => (clone $query)->count()),
        ];
    }
}
