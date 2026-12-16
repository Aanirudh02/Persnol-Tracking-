<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\CreditDebtPayment;
use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use Carbon\Carbon;

/**
 * Payments of a credit/debt and the expense / income one payment can be filed as. Used by the
 * Credits and Debts pages and by "Settle" on a person, so both follow the same limits.
 */
class CreditDebtPaymentService
{
    /**
     * Error when this amount cannot be filed (the credit/debt would be counted twice), or null.
     * Only the amount owed can be filed: the extra part of a payment is never income or expense.
     */
    public function filingError(CreditDebt $creditDebt, float $amount): ?string
    {
        return $creditDebt->type === 'credit'
            ? $this->alreadyExpensedError($creditDebt, $amount)
            : $this->alreadyIncomeError($creditDebt, $amount);
    }

    /**
     * Error message when filing this amount as an expense would count the credit/debt twice.
     */
    public function alreadyExpensedError(CreditDebt $creditDebt, float $amount): ?string
    {
        $left = $creditDebt->unexpensedAmount();
        if ($amount - $left <= 0.01) {
            return null;
        }

        return '₹'.number_format($creditDebt->expensedAmount(), 2).' of this '.$creditDebt->type
            .' is already recorded as an expense; only ₹'.number_format($left, 2)
            .' can still be filed. Use "Add payment" to record a repayment without a new expense.';
    }

    /**
     * Error message when adding this amount as income would count the debt twice.
     */
    public function alreadyIncomeError(CreditDebt $creditDebt, float $amount): ?string
    {
        $recorded = $creditDebt->incomeRecordedAmount();
        $left = round(max(0, (float) $creditDebt->amount - (float) $creditDebt->settled_discount_amount - $recorded), 2);
        if ($amount - $left <= 0.01) {
            return null;
        }

        return '₹'.number_format($recorded, 2).' of this debt is already recorded as income; only ₹'.number_format($left, 2).' can still be added.';
    }

    /**
     * Save a payment, file it when asked, and refresh what is paid. Run inside a transaction.
     *
     * @param  array{amount: float|string, paid_on: string, payment_method?: ?string, notes?: ?string}  $data
     */
    public function add(CreditDebt $creditDebt, array $data, bool $file = false): CreditDebtPayment
    {
        $owedPart = round(min((float) $data['amount'], $creditDebt->remaining()), 2);

        $payment = CreditDebtPayment::create([
            'credit_debt_id' => $creditDebt->id,
            'amount' => $data['amount'],
            'paid_on' => $data['paid_on'],
            'payment_method' => $data['payment_method'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        if ($file && $owedPart > 0) {
            $this->file($creditDebt, $payment, $owedPart);
        }

        if (filled($data['payment_method'] ?? null)) {
            $creditDebt->payment_method = $data['payment_method'];
        }

        $creditDebt->refreshPaidAmount();

        return $payment;
    }

    /**
     * The part of a recorded payment that was owed; what was paid extra is left out.
     */
    public function owedPartOf(CreditDebt $creditDebt, CreditDebtPayment $payment): float
    {
        return round(max(0, (float) $payment->amount - $creditDebt->extraPaid()), 2);
    }

    public function file(CreditDebt $creditDebt, CreditDebtPayment $payment, float $amount): Expense|Income
    {
        return $creditDebt->type === 'credit'
            ? $this->fileAsExpense($creditDebt, $payment, $amount)
            : $this->fileAsIncome($creditDebt, $payment, $amount);
    }

    /**
     * One credit due payment becomes one separate expense, linked to the credit and to the payment row.
     */
    private function fileAsExpense(CreditDebt $creditDebt, CreditDebtPayment $payment, float $amount): Expense
    {
        $category = ExpenseCategory::firstOrCreate(
            ['name' => 'Debt Repayment', 'user_id' => null],
            ['icon' => 'hand-coins', 'color' => '#6366f1', 'is_archived' => false, 'is_voluntary' => false]
        );

        $paidOn = $payment->paid_on->toDateString();
        $friendName = $creditDebt->friend?->name ?? 'Friend';
        $expense = Expense::create([
            'user_id' => $creditDebt->user_id,
            'credit_debt_id' => $creditDebt->id,
            'daily_record_id' => DailyRecord::forUserOnDate($creditDebt->user_id, $paidOn)->id,
            'category_id' => $category->id,
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $paidOn,
            'time' => Carbon::now()->format('H:i'),
            'description' => 'Credit due payment to '.$friendName.($creditDebt->description ? ' ('.$creditDebt->description.')' : ''),
            'payment_method' => $payment->payment_method ?: ($creditDebt->payment_method ?: 'Cash'),
            'paid_by' => 'Me',
            'paid_by_type' => 'me',
            'notes' => trim(($payment->notes ?? '')."\nLinked to Credit #".$creditDebt->id.' · payment #'.$payment->id),
            'is_voluntary' => false,
        ]);

        $payment->update(['expense_id' => $expense->id]);
        $creditDebt->linked_expense_id = $expense->id;
        $creditDebt->save();

        return $expense;
    }

    /**
     * One debt payment received becomes one separate income, linked to the debt and to the payment row.
     */
    private function fileAsIncome(CreditDebt $creditDebt, CreditDebtPayment $payment, float $amount): Income
    {
        $category = IncomeCategory::firstOrCreate(
            ['name' => 'Debt Recovery', 'user_id' => null],
            ['icon' => 'wallet', 'color' => '#10b981', 'is_archived' => false]
        );

        $paidOn = $payment->paid_on->toDateString();
        $friendName = $creditDebt->friend?->name ?? 'Friend';

        $income = Income::create([
            'user_id' => $creditDebt->user_id,
            'credit_debt_id' => $creditDebt->id,
            'daily_record_id' => DailyRecord::forUserOnDate($creditDebt->user_id, $paidOn)->id,
            'category_id' => $category->id,
            'amount' => $amount,
            'source' => 'Debt Collection: '.$friendName,
            'date' => $paidOn,
            'time' => Carbon::now()->format('H:i'),
            'payment_method' => $payment->payment_method ?: ($creditDebt->payment_method ?: 'Cash'),
            'description' => 'Received from '.$friendName.($creditDebt->description ? ' ('.$creditDebt->description.')' : ''),
            'notes' => trim(($payment->notes ?? '')."\nLinked to Debt #".$creditDebt->id.' · payment #'.$payment->id),
        ]);

        $payment->update(['income_id' => $income->id]);
        $creditDebt->linked_income_id = $income->id;
        $creditDebt->save();

        return $income;
    }
}
