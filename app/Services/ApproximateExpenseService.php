<?php

namespace App\Services;

use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\PersonalExpense;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Expenses with an amount that is not exact. They are normal or personal expense rows, so totals, balance
 * and the register count them; only this service adds, changes, deletes and replaces them.
 */
class ApproximateExpenseService
{
    public const BOOKS = ['normal' => 'Normal expense', 'personal' => 'Personal expense'];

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
     * @param  array{name: string, amount: float|string, date: string, category_id: int|string, payment_method: string, notes: ?string, done_by: ?string, my_part: ?string}  $data
     */
    public function save(int $userId, string $book, array $data, Expense|PersonalExpense|null $expense = null): Expense|PersonalExpense
    {
        return DB::transaction(function () use ($userId, $book, $data, $expense): Expense|PersonalExpense {
            // Moved to the other list: the old row goes, a new one is made there
            if ($expense !== null && self::bookOf($expense) !== $book) {
                $this->delete($expense);
                $expense = null;
            }

            $values = [
                'user_id' => $userId,
                'category_id' => $data['category_id'],
                'amount' => $data['amount'],
                'gst_amount' => 0,
                'date' => $data['date'],
                'time' => $expense?->time ?? now()->format('H:i'),
                'description' => $data['name'],
                'payment_method' => $data['payment_method'],
                'notes' => $data['notes'] ?? null,
                'is_approximate' => true,
                'approx_amount' => $data['amount'],
                ...($book === 'personal'
                    ? ['done_by' => $data['done_by'] ?: 'Me', 'classification' => 'necessary', 'is_voluntary' => false, 'is_archived' => false]
                    : ['daily_record_id' => DailyRecord::forUserOnDate($userId, $data['date'])->id, 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false]),
            ];

            if ($expense !== null) {
                $expense->update($values);
            } else {
                $expense = $book === 'personal' ? PersonalExpense::create($values) : Expense::create($values);
            }

            if ($expense instanceof PersonalExpense) {
                $this->fileMyPart($expense->refresh(), $data['my_part'] ?? 'none');
            }

            return $expense;
        });
    }

    public function delete(Expense|PersonalExpense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            if ($expense instanceof PersonalExpense) {
                $expense->linkedExpense()->withTrashed()->first()?->forceDelete();
            }
            $expense->forceDelete();
        });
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
            $this->delete($approximate);
        });

        return true;
    }

    private function fileMyPart(PersonalExpense $expense, string $choice): void
    {
        if ($choice === 'expense' && $expense->myPart() > 0) {
            $expense->syncLinkedNormalExpense();

            return;
        }
        $expense->linkedExpense?->forceDelete();
        $expense->update(['expense_id' => null, 'adjusts_register' => $choice === 'adjustment' && $expense->myPart() > 0]);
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
