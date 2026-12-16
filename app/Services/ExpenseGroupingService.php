<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Groups of normal and personal expenses.
 */
class ExpenseGroupingService
{
    /**
     * @param  Collection<int, Expense|PersonalExpense>  $expenses
     */
    public function create(string $type, int $userId, Collection $expenses, ?string $name = null): ExpenseGroup|PersonalExpenseGroup
    {
        return DB::transaction(function () use ($type, $userId, $expenses, $name): ExpenseGroup|PersonalExpenseGroup {
            $first = $expenses->first();
            $group = $type === 'personal'
                ? PersonalExpenseGroup::create(['user_id' => $userId, 'name' => filled($name) ? $name : ($first->description ?: 'Personal Expense Group')])
                : ExpenseGroup::create(['user_id' => $userId, 'name' => filled($name) ? $name : ($first->description ?: 'Expense Group')]);

            $this->add($group, $expenses);

            return $group;
        });
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $expenses
     */
    public function add(ExpenseGroup|PersonalExpenseGroup $group, Collection $expenses): void
    {
        $column = $group instanceof PersonalExpenseGroup ? 'personal_expense_group_id' : 'expense_group_id';

        $expenses->each->update([$column => $group->id]);
    }

    /**
     * A group needs two expenses: with fewer left it is removed and the last one stands alone.
     * Returns whether it was removed.
     */
    public function dissolveIfTooSmall(ExpenseGroup|PersonalExpenseGroup $group): bool
    {
        if ($this->members($group)->count() > 1) {
            return false;
        }

        $this->dissolve($group);

        return true;
    }

    public function dissolve(ExpenseGroup|PersonalExpenseGroup $group): void
    {
        $column = $group instanceof PersonalExpenseGroup ? 'personal_expense_group_id' : 'expense_group_id';

        DB::transaction(function () use ($group, $column): void {
            $this->members($group)->update([$column => null]);
            $group->delete();
        });
    }

    private function members(ExpenseGroup|PersonalExpenseGroup $group): mixed
    {
        return $group instanceof PersonalExpenseGroup ? $group->personalExpenses() : $group->expenses();
    }
}
