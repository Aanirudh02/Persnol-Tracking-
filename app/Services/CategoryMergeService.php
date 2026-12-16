<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Merges one normal or personal expense category into another, and brings it back out later.
 * The merged category is archived with merged_into_id set; the audit log keeps which expenses moved.
 */
class CategoryMergeService
{
    public function __construct(private CategoryTreeService $tree) {}

    /**
     * Why a category may not be merged into the other one, or null when it is allowed.
     */
    public function mergeError(ExpenseCategory|PersonalExpenseCategory $source, ExpenseCategory|PersonalExpenseCategory $target, int $userId): ?string
    {
        if ($target->user_id !== null && (int) $target->user_id !== $userId) {
            return 'That category is not available.';
        }

        if ($target->is($source)) {
            return 'A category cannot be merged into itself.';
        }

        foreach ([$source, $target] as $category) {
            if ($this->tree->isProtected($category)) {
                return "'{$category->name}' is a special category and cannot be merged.";
            }

            if ($category->is_archived) {
                return "'{$category->name}' is archived.";
            }
        }

        if ((int) $target->parent_id === (int) $source->id) {
            return "'{$target->name}' is a subcategory of '{$source->name}'. Make it a main category first, or merge '{$target->name}' into '{$source->name}'.";
        }

        if ($target->user_id !== null && $this->items($source)->where('user_id', '!=', $userId)->exists()) {
            return "Other people use '{$source->name}'. Merge it into a shared category instead.";
        }

        return null;
    }

    /**
     * What the merge would affect, shown before confirming.
     *
     * @return array{category: string, target: string, expense_count: int, expense_total: float, subcategories: array<int, string>, new_parent: string, fuel_warning: bool}
     */
    public function preview(ExpenseCategory|PersonalExpenseCategory $source, ExpenseCategory|PersonalExpenseCategory $target, int $userId): array
    {
        $items = $this->modelOfItems($source)::query()
            ->where('user_id', $userId)
            ->where('category_id', $source->id)
            ->when($source instanceof ExpenseCategory, fn (Builder $query) => $query->whereNull('parent_id'));

        return [
            'category' => $source->label,
            'target' => $target->label,
            'expense_count' => (clone $items)->count(),
            'expense_total' => round((float) (clone $items)->sum(DB::raw('amount + gst_amount')), 2),
            'subcategories' => $source->children()->whereNull('merged_into_id')->orderBy('name')->pluck('name')->all(),
            'new_parent' => $target->mainName(),
            'fuel_warning' => $source instanceof ExpenseCategory && $this->isFuelName($source->label) && ! $this->isFuelName($target->label),
        ];
    }

    /**
     * Moves every expense (those in the trash too) to the target, puts subcategories under the target's
     * main category, and archives the merged category. The target may get a new name at the same time.
     */
    public function merge(string $type, ExpenseCategory|PersonalExpenseCategory $source, ExpenseCategory|PersonalExpenseCategory $target, ?string $newName = null): AuditLog
    {
        return DB::transaction(function () use ($type, $source, $target, $newName): AuditLog {
            $this->keepItemsOfOlderStatements($type, [(int) $source->id, (int) $target->id]);

            $itemIds = $this->items($source)->pluck('id')->all();
            $childIds = $source->children()->pluck('id')->all();
            $oldName = $target->name;
            $newName = filled($newName) ? trim($newName) : $oldName;
            $target->update(['name' => $newName]);
            $main = $target->mainCategory();

            $this->items($source)->toBase()->update(['category_id' => $target->id]);
            $source->children()->update(['parent_id' => $main->id]);
            $source->update(['is_archived' => true, 'merged_into_id' => $target->id]);
            $this->tree->syncLinkedColors($main);

            return AuditService::log(
                module: $this->tree->auditModule($type),
                recordId: $source->id,
                action: 'merge',
                oldValues: ['item_ids' => $itemIds, 'child_ids' => $childIds, 'target_name' => $oldName],
                newValues: ['merged_into' => $target->id, 'children_parent' => $main->id, 'target_name' => $newName],
                reason: "Merged '{$source->name}' into '{$oldName}'".($newName === $oldName ? '' : ", now called '{$newName}'"),
            );
        });
    }

    /**
     * Brings a merged category back with the expenses that came from it. Expenses that were given
     * another category after the merge stay where they are.
     *
     * @return ?string the reason it cannot be brought back, or null when done
     */
    public function bringBack(string $type, ExpenseCategory|PersonalExpenseCategory $source): ?string
    {
        if ($source->merged_into_id === null) {
            return "'{$source->name}' is not merged into another category.";
        }

        if ($source->parent?->is_archived) {
            return "Unarchive '{$source->parent->name}' first: a subcategory cannot be active under an archived category.";
        }

        $log = AuditLog::query()
            ->where('module', $this->tree->auditModule($type))
            ->where('record_id', $source->id)
            ->where('action', 'merge')
            ->latest('id')
            ->first();

        DB::transaction(function () use ($type, $source, $log): void {
            $target = $source->mergeTarget();

            foreach (array_chunk($log->old_values['item_ids'] ?? [], 500) as $ids) {
                $this->items($target)->whereKey($ids)->toBase()->update(['category_id' => $source->id]);
            }

            if ($source->parent_id === null) {
                $source::query()
                    ->whereKey($log->old_values['child_ids'] ?? [])
                    ->where('parent_id', $log->new_values['children_parent'] ?? null)
                    ->update(['parent_id' => $source->id]);
            }

            $mergedInto = $source->mergedInto;
            if ($mergedInto !== null && isset($log->new_values['target_name']) && $mergedInto->name === $log->new_values['target_name']) {
                $mergedInto->update(['name' => $log->old_values['target_name']]);
            }

            $source->update(['is_archived' => false, 'merged_into_id' => null]);
            $this->tree->syncLinkedColors($source->mainCategory());

            AuditService::log(
                module: $this->tree->auditModule($type),
                recordId: $source->id,
                action: 'merge_undo',
                oldValues: ['merged_into' => $target->id],
                newValues: ['merged_into' => null],
                reason: "Brought '{$source->name}' back out of '{$target->name}'",
            );
            $log?->update(['action' => 'merge_undone']);
        });

        return null;
    }

    /**
     * Statements made before items were saved with them are listed by category. Their items are fixed
     * before expenses change category, so an old statement never gains or loses a line.
     *
     * @param  array<int, int>  $categoryIds  the categories expenses leave or join
     */
    public function keepItemsOfOlderStatements(string $type, array $categoryIds): void
    {
        $personal = $type === 'personal';
        $model = $personal ? PersonalExpense::class : Expense::class;

        ExpenseStatement::query()
            ->where('type', $personal ? 'personal' : 'normal')
            ->get()
            ->filter(fn (ExpenseStatement $statement): bool => ! is_array($statement->custom_expense_ids)
                && array_intersect(array_map('intval', $statement->category_ids ?? []), $categoryIds) !== [])
            ->each(function (ExpenseStatement $statement) use ($model, $personal): void {
                $ids = $model::query()
                    ->where('user_id', $statement->user_id)
                    ->whereIn('category_id', $statement->category_ids)
                    ->where('is_voluntary', false)
                    ->where('created_at', '<=', $statement->created_at)
                    ->when(! $personal, fn (Builder $query) => $query->whereNull('parent_id'))
                    ->when($statement->start_date && $statement->end_date, fn (Builder $query) => $query->whereBetween('date', [$statement->start_date->toDateString(), $statement->end_date->toDateString()]))
                    ->pluck('id')
                    ->all();

                $statement->custom_expense_ids = $ids;
                $statement->save();
            });
    }

    /**
     * Every expense filed on the category itself, of any user, sub-items and trash included.
     *
     * @return Builder<Expense>|Builder<PersonalExpense>
     */
    private function items(ExpenseCategory|PersonalExpenseCategory $category): Builder
    {
        return $this->modelOfItems($category)::query()->withTrashed()->where('category_id', $category->id);
    }

    /**
     * @return class-string<Expense|PersonalExpense>
     */
    private function modelOfItems(ExpenseCategory|PersonalExpenseCategory $category): string
    {
        return $category instanceof PersonalExpenseCategory ? PersonalExpense::class : Expense::class;
    }

    private function isFuelName(string $name): bool
    {
        return preg_match('/petrol|fuel|diesel/i', $name) === 1;
    }
}
