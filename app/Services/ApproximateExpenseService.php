<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\PersonalExpense;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Expenses with an amount that is not exact. They are normal or personal expense rows, so totals, balance
 * and the register count them. They are saved by the same form and code as real ones
 * (ApproximateExpenseController); this service marks, deletes and replaces them.
 */
class ApproximateExpenseService
{
    public const BOOKS = ['normal' => 'Normal expense', 'personal' => 'Personal expense'];

    public function __construct(private ExpenseDeletionService $deletion) {}

    /**
     * @return Collection<int, Expense|PersonalExpense> latest first; the normal copy of a personal one is not listed
     */
    public function waiting(int $userId): Collection
    {
        return $this->both(
            Expense::query()->approximate($userId)->whereNotIn('id', PersonalExpense::query()->where('user_id', $userId)->whereNotNull('expense_id')->select('expense_id'))->with('category.parent')->get(),
            PersonalExpense::query()->approximate($userId)->with(['category.parent', 'payers', 'paymentLines'])->get(),
        );
    }

    /**
     * @return Collection<int, Expense|PersonalExpense>
     */
    public function madeReal(int $userId, int $limit = 20): Collection
    {
        return $this->both(
            Expense::query()->madeReal($userId)->with('category.parent')->latest('date')->latest('id')->limit($limit)->get(),
            PersonalExpense::query()->madeReal($userId)->with('category.parent')->latest('date')->latest('id')->limit($limit)->get(),
        )->take($limit);
    }

    public static function bookOf(Expense|PersonalExpense $expense): string
    {
        return $expense instanceof PersonalExpense ? 'personal' : 'normal';
    }

    /**
     * Rows just saved by the normal or personal expense form are approximate from now on.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $saved
     */
    public function mark(Collection $saved): void
    {
        foreach ($saved as $expense) {
            $expense->update(['is_approximate' => true, 'approx_amount' => $expense->totalAmount()]);
            if ($expense instanceof PersonalExpense) {
                $expense->unsetRelation('linkedExpense')->linkedExpense?->update(['is_approximate' => true]);
            }
        }
    }

    /**
     * It goes for good, with its normal copy and its part in friends' balances.
     */
    public function delete(Expense|PersonalExpense $expense): void
    {
        $this->deletion->delete($expense, null, permanent: true);
    }

    /**
     * Why it cannot be deleted or replaced, or null.
     */
    public function blockReason(Expense|PersonalExpense $expense): ?string
    {
        return $this->deletion->attachedReason($expense);
    }

    /**
     * Before the real one is saved: the approximate row has to be able to go.
     */
    public function assertCanBeReplaced(int $userId, mixed $key): void
    {
        $approximate = $this->find($userId, $key);
        if ($approximate !== null && ($reason = $this->blockReason($approximate)) !== null) {
            throw ValidationException::withMessages(['amount' => $reason]);
        }
    }

    /**
     * The approximate expense an Add form was opened from ("normal-12"), or null.
     */
    public function find(int $userId, mixed $key): Expense|PersonalExpense|null
    {
        if (! is_string($key) || preg_match('/^(normal|personal)-(\d{1,18})$/', $key, $match) !== 1) {
            return null;
        }

        return ($match[1] === 'personal' ? PersonalExpense::query() : Expense::query())->approximate($userId)->find((int) $match[2]);
    }

    /**
     * The real expense was saved (several rows when more than one method paid): it keeps what the
     * approximate amount was, and the approximate row goes.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $real
     */
    public function replace(int $userId, mixed $key, Collection $real): bool
    {
        $approximate = $this->find($userId, $key);
        if ($approximate === null || $real->isEmpty()) {
            return false;
        }
        DB::transaction(function () use ($approximate, $real): void {
            $total = $real->sum->totalAmount();
            $left = $approximate->totalAmount();
            foreach ($real->values() as $index => $row) {
                $part = $index === $real->count() - 1 || $total <= 0 ? $left : round($approximate->totalAmount() * $row->totalAmount() / $total, 2);
                $row->update(['approx_amount' => $part]);
                $left = round($left - $part, 2);
            }
            $this->movePhotos($approximate, $real->first());
            $this->delete($approximate);
        });

        return true;
    }

    /**
     * The receipt and photos go along to the real expense, unless it has its own receipt.
     */
    private function movePhotos(Expense|PersonalExpense $from, Expense|PersonalExpense $to): void
    {
        if ($from->receipt_image && ! $to->receipt_image) {
            $to->update(['receipt_image' => $from->receipt_image]);
        }
        $from->attachments()->update(['attachable_type' => $to->getMorphClass(), 'attachable_id' => $to->id]);
    }

    /**
     * @param  Collection<int, Expense>  $normal
     * @param  Collection<int, PersonalExpense>  $personal
     * @return Collection<int, Expense|PersonalExpense>
     */
    private function both(Collection $normal, Collection $personal): Collection
    {
        return $normal->toBase()->concat($personal)->sortByDesc(fn (Expense|PersonalExpense $expense): string => $expense->date->toDateString().' '.$expense->created_at)->values();
    }
}
