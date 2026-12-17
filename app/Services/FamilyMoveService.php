<?php

namespace App\Services;

use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\FamilyMove;
use App\Models\Income;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves and deletes money moves in the family, with the income or expense made from one.
 */
class FamilyMoveService
{
    public function __construct(
        private FinanceService $finance,
        private ExpenseDeletionService $deletion,
        private MoneyBackService $moneyBacks,
    ) {}

    /**
     * @param  array<string, mixed>  $values  columns of family_moves
     * @param  bool  $isLinked  also my income (money to me) or my normal expense (money from me)
     */
    public function save(int $userId, array $values, bool $isLinked, ?int $categoryId, ?FamilyMove $move = null): FamilyMove
    {
        return DB::transaction(function () use ($userId, $values, $isLinked, $categoryId, $move): FamilyMove {
            $move ??= new FamilyMove(['user_id' => $userId]);
            $this->assertLinkedCanChange($move);
            $move->fill($values)->save();
            $move->load(['fromMember', 'toMember', 'income', 'expense']);

            $isLinked && $move->isToMe() ? $this->saveIncome($move) : $this->dropIncome($move);
            $isLinked && $move->isFromMe() ? $this->saveExpense($move, $categoryId) : $this->dropExpense($move);

            return $move;
        });
    }

    /**
     * Deletes the move, what was given back of it, and their linked income or expense.
     */
    public function delete(FamilyMove $move): void
    {
        DB::transaction(function () use ($move): void {
            foreach ([...$move->givenBack, $move] as $item) {
                $this->assertLinkedCanChange($item);
                $this->dropIncome($item);
                $this->dropExpense($item);
                $item->delete();
            }
        });
    }

    private function saveIncome(FamilyMove $move): void
    {
        $values = [
            'amount' => $move->amount,
            'source' => mb_substr($move->giver(), 0, 100),
            'date' => $move->date->toDateString(),
            'payment_method' => $move->payment_method,
            'description' => 'Money from '.$move->giver(),
            'daily_record_id' => DailyRecord::forUserOnDate($move->user_id, $move->date)->id,
        ];
        if ($move->income) {
            $this->moneyBacks->assertAmountCoversMoneyBack($move->income, (float) $move->amount);
            $old = $move->income->only(array_keys($values));
            $move->income->update($values);
            AuditService::log('income', $move->income->id, 'updated', $old, $values, 'Family money changed');

            return;
        }

        $income = Income::create([...$values, 'user_id' => $move->user_id, 'time' => now()->format('H:i'), 'tally_mode' => 'separate', 'notes' => $move->notes]);
        $move->update(['income_id' => $income->id]);
        AuditService::log('income', $income->id, 'created', null, $income->toArray(), 'From family money');
    }

    private function saveExpense(FamilyMove $move, ?int $categoryId): void
    {
        $values = [
            'amount' => $move->amount,
            'category_id' => $categoryId ?? $move->expense?->category_id,
            'date' => $move->date->toDateString(),
            'payment_method' => $move->payment_method,
            'description' => 'Given to '.$move->taker(),
            'daily_record_id' => DailyRecord::forUserOnDate($move->user_id, $move->date)->id,
        ];
        if ($move->expense) {
            $this->moneyBacks->assertAmountCoversMoneyBack($move->expense, (float) $move->amount);
            $old = $move->expense->only(array_keys($values));
            $move->expense->update($values);
            AuditService::log('expense', $move->expense->id, 'updated', $old, $values, 'Family money changed');

            return;
        }

        $expense = Expense::create([
            ...$values, 'user_id' => $move->user_id, 'gst_amount' => 0, 'time' => now()->format('H:i'), 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false, 'notes' => $move->notes,
        ]);
        $move->update(['expense_id' => $expense->id]);
        AuditService::log('expense', $expense->id, 'created', null, $expense->toArray(), 'From family money');
    }

    private function dropIncome(FamilyMove $move): void
    {
        $income = $move->income;
        if ($income !== null) {
            AuditService::log('income', $income->id, 'deleted', $income->toArray(), null, 'Family money changed');
            $income->tallies()->delete();
            $income->delete();
        }
        if ($move->income_id !== null) {
            $move->update(['income_id' => null]);
        }
    }

    private function dropExpense(FamilyMove $move): void
    {
        $expense = $move->expense;
        if ($expense !== null) {
            $this->deletion->dissolveSmallGroups($this->deletion->delete($expense, null, $this->deletion->isPermanent($expense)));
        }
        if ($move->expense_id !== null) {
            $move->update(['expense_id' => null]);
        }
    }

    private function assertLinkedCanChange(FamilyMove $move): void
    {
        if ($move->income && ! $this->finance->canEdit('income', $move->income)) {
            throw ValidationException::withMessages(['amount' => 'The income made from this is locked, so it cannot be changed.']);
        }
        if ($move->expense && $block = $this->deletion->blockReason($move->expense)) {
            throw ValidationException::withMessages(['amount' => 'The expense made from this cannot be changed. '.$block['message']]);
        }
    }
}
