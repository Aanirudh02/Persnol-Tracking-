<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FuelEntry;
use App\Models\PersonalExpense;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps one petrol fill from being two expenses.
 */
class FuelExpenseService
{
    /**
     * The expense that was typed in for this fill already: same day, same amount, petrol, and of no other fill.
     * A personal one gets its normal copy, which counts once when both lists are added up.
     */
    public function alreadyTyped(FuelEntry $fuel): ?Expense
    {
        $same = fn (Builder $query): Builder => $query->liveFor($fuel->user_id)
            ->where('is_approximate', false)
            ->whereDate('date', $fuel->date->toDateString())
            ->whereRaw('ABS(amount + COALESCE(gst_amount, 0) - ?) < 0.005', [(float) $fuel->amount])
            ->where(fn (Builder $query) => $query->whereLike('description', '%petrol%')
                ->orWhereLike('description', '%fuel%')
                ->orWhereHas('category', fn (Builder $category) => $category->whereLike('name', '%petrol%')->orWhereLike('name', '%fuel%')))
            ->orderBy('id');

        $normal = $same(Expense::query())
            ->whereNotIn('id', FuelEntry::query()->where('user_id', $fuel->user_id)->whereNotNull('expense_id')->select('expense_id'))
            ->first();

        return $normal ?? $same(PersonalExpense::query())->whereNull('expense_id')->whereDoesntHave('payers')->first()?->syncLinkedNormalExpense();
    }
}
