<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\CreditDebtPayment;
use App\Models\Expense;
use App\Models\Income;
use App\Models\PersonalExpense;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every way a credit/debt link can be broken: deleting the credit/debt, deleting one of its
 * payments, or deleting the expense / personal expense / income filed from it. Each one asks
 * the user first (see deleteChoiceFor / the payment and credit delete dialogs) and then
 * leaves no link pointing at a deleted record.
 *
 * A soft-deleted record keeps its credit_debt_id and its payment keeps pointing at it while
 * the payment has not been filed again, so restoring it from trash brings the link back.
 */
class CreditDebtUnlinkService
{
    public const FIELD = 'credit_link_action';

    public const UNLINK = 'unlink';

    public const DELETE_PAYMENT = 'delete_payment';

    public const DELETE_CREDIT = 'delete_credit';

    public const KEEP_RECORD = 'keep_record';

    public const DELETE_RECORD = 'delete_record';

    public function __construct(protected FinanceLinkService $financeLinkService) {}

    /**
     * The question to ask before deleting a record that is linked to a credit/debt, or null when
     * it is not linked or the user already answered.
     *
     * @param  array<string, mixed>  $carry  other inputs of the delete request to send again
     * @return array<string, mixed>|null
     */
    public function deleteChoiceFor(Expense|PersonalExpense|Income $record, Request $request, string $actionUrl, array $carry = []): ?array
    {
        if ($request->filled(self::FIELD)) {
            return null;
        }

        $creditDebt = $record->creditDebt;
        $payments = $record->creditDebtPayments()->get();
        if (! $creditDebt && $payments->isEmpty()) {
            return null;
        }

        $creditDebt ??= $payments->first()->creditDebt;
        $credit = ucfirst($creditDebt->type).' #'.$creditDebt->id.' · '.($creditDebt->friend?->name ?? 'Friend');
        $kind = $this->kindLabel($record);
        $paid = (float) $payments->sum('amount');

        $choices = $payments->isNotEmpty()
            ? [
                ['value' => self::UNLINK, 'label' => 'Delete '.strtolower($kind).' only', 'detail' => 'The payment of ₹'.number_format($paid, 2).' stays on '.$credit.' and can be filed again.', 'tone' => 'neutral'],
                ['value' => self::DELETE_PAYMENT, 'label' => 'Also delete the payment', 'detail' => $credit.': ₹'.number_format($paid, 2).' goes back to still due.', 'tone' => 'danger'],
            ]
            : [
                ['value' => self::UNLINK, 'label' => 'Delete '.strtolower($kind).' only', 'detail' => $credit.' stays as it is.', 'tone' => 'neutral'],
                ['value' => self::DELETE_CREDIT, 'label' => 'Also delete the '.$creditDebt->type, 'detail' => 'Removes '.$credit.' and its payments. Its other linked records stay, unlinked.', 'tone' => 'danger'],
            ];

        return [
            'title' => 'Delete linked '.strtolower($kind).'?',
            'message' => 'This '.strtolower($kind).' is linked to a '.$creditDebt->type.'. What should happen to the link?',
            'lines' => [
                ['label' => $kind.' #'.$record->id, 'detail' => '₹'.number_format($this->amountOf($record), 2).' · '.$record->date?->format('d M Y')],
                ['label' => $credit, 'detail' => '₹'.number_format((float) $creditDebt->amount, 2).($payments->isNotEmpty() ? ' · payment ₹'.number_format($paid, 2) : ' · filed from its amount')],
            ],
            'field' => self::FIELD,
            'action' => $actionUrl,
            'method' => 'DELETE',
            'carry' => array_filter($carry, fn ($value) => $value !== null && $value !== ''),
            'choices' => $choices,
        ];
    }

    /**
     * Apply the user's answer just before the record is deleted.
     */
    public function beforeRecordDeleted(Expense|PersonalExpense|Income $record, ?string $action, bool $permanent): void
    {
        $payments = $record->creditDebtPayments()->get();
        $creditDebt = $record->creditDebt;

        if ($payments->isNotEmpty() && $action === self::DELETE_PAYMENT) {
            $credits = $payments->map->creditDebt->filter()->unique('id');
            $payments->each->delete();
            $this->forgetRecord($record);
            $credits->each(fn (CreditDebt $credit) => $this->refresh($credit));

            return;
        }

        if ($payments->isEmpty() && $creditDebt && $action === self::DELETE_CREDIT) {
            $this->forgetRecord($record);
            $this->deleteCreditDebt($creditDebt, false);

            return;
        }

        // Unlink only. A record in trash keeps its links so a restore brings them back.
        if ($permanent) {
            $this->forgetRecord($record);
        }
    }

    /**
     * Delete a credit/debt; its linked records are deleted too or kept, unlinked.
     */
    public function deleteCreditDebt(CreditDebt $creditDebt, bool $deleteLinkedRecords): void
    {
        DB::transaction(function () use ($creditDebt, $deleteLinkedRecords): void {
            foreach ($this->recordsOf($creditDebt, true) as $record) {
                if ($deleteLinkedRecords && ! $record->trashed()) {
                    $this->deleteRecord($record);
                }
                $record->credit_debt_id = null;
                $record->saveQuietly();
            }

            $this->financeLinkService->removeCreditDebtLink($creditDebt);
            $creditDebt->payments()->delete();
            $creditDebt->delete();
        });
    }

    /**
     * Delete one credit/debt payment; the expense / income it was filed as is kept (unlinked) or deleted.
     */
    public function deletePayment(CreditDebtPayment $payment, ?string $action): void
    {
        DB::transaction(function () use ($payment, $action): void {
            $creditDebt = $payment->creditDebt;

            foreach ($this->filedRecords($payment) as $record) {
                $stillUsed = CreditDebtPayment::query()
                    ->whereKeyNot($payment->id)
                    ->where($this->paymentColumn($record), $record->id)
                    ->exists();
                if ($stillUsed) {
                    continue;
                }

                if ($action === self::DELETE_RECORD && ! $record->trashed()) {
                    $this->deleteRecord($record);
                }

                $this->forgetRecord($record);
            }

            $payment->delete();
            $this->refresh($creditDebt);
        });
    }

    /**
     * Before a payment is filed again, its old record in trash stops counting for the credit,
     * so restoring that record later cannot count the payment twice.
     */
    public function releaseTrashedFiling(CreditDebtPayment $payment): void
    {
        foreach ($this->filedRecords($payment) as $record) {
            if ($record->trashed()) {
                $record->credit_debt_id = null;
                $record->saveQuietly();
                $payment->{$this->paymentColumn($record)} = null;
            }
        }
        $payment->save();
    }

    /**
     * Expense / personal expense / income a payment was filed as, trashed ones included.
     *
     * @return Collection<int, Expense|PersonalExpense|Income>
     */
    public function filedRecords(CreditDebtPayment $payment): Collection
    {
        return collect([
            $payment->expense_id ? Expense::withTrashed()->find($payment->expense_id) : null,
            $payment->personal_expense_id ? PersonalExpense::withTrashed()->find($payment->personal_expense_id) : null,
            $payment->income_id ? Income::withTrashed()->find($payment->income_id) : null,
        ])->filter()->values();
    }

    /**
     * The live record a payment was filed as (a record in trash does not count).
     */
    public function liveFiling(CreditDebtPayment $payment): Expense|PersonalExpense|Income|null
    {
        return $payment->expense ?? $payment->personalExpense ?? $payment->income;
    }

    public function kindLabel(Expense|PersonalExpense|Income $record): string
    {
        return match (true) {
            $record instanceof Expense => 'Expense',
            $record instanceof PersonalExpense => 'Personal expense',
            default => 'Income',
        };
    }

    public function amountOf(Expense|PersonalExpense|Income $record): float
    {
        return $record instanceof Expense ? $record->totalAmount() : round((float) $record->amount, 2);
    }

    /**
     * Remove every link between a record and its credit/debt and payments.
     */
    private function forgetRecord(Expense|PersonalExpense|Income $record): void
    {
        $column = $this->paymentColumn($record);
        CreditDebtPayment::query()->where($column, $record->id)->update([$column => null]);
        CreditDebt::query()->where('linked_'.$column, $record->id)->update(['linked_'.$column => null]);

        $record->credit_debt_id = null;
        $record->saveQuietly();
    }

    private function deleteRecord(Expense|PersonalExpense|Income $record): void
    {
        if ($record instanceof Expense) {
            $this->financeLinkService->removeExpenseFriendLink($record);
            $record->incomeTallies()->delete();
        }

        if ($record instanceof Income) {
            $record->tallies()->delete();
        }

        $record->delete();
    }

    /**
     * @return Collection<int, Expense|PersonalExpense|Income>
     */
    private function recordsOf(CreditDebt $creditDebt, bool $withTrashed): Collection
    {
        $query = fn ($relation) => $withTrashed ? $relation->withTrashed()->get() : $relation->get();

        return collect()
            ->concat($query($creditDebt->linkedExpenses()))
            ->concat($query($creditDebt->linkedPersonalExpenses()))
            ->concat($query($creditDebt->linkedIncomes()));
    }

    private function paymentColumn(Expense|PersonalExpense|Income $record): string
    {
        return match (true) {
            $record instanceof Expense => 'expense_id',
            $record instanceof PersonalExpense => 'personal_expense_id',
            default => 'income_id',
        };
    }

    private function refresh(CreditDebt $creditDebt): void
    {
        $creditDebt->refreshPaidAmount();
        $creditDebt->save();
        $this->financeLinkService->syncCreditDebtToFriend($creditDebt->fresh());
    }
}
