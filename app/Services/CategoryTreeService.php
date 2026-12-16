<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Moves a normal or personal expense category under another one (or back to a main category).
 * Only parent_id changes: expenses keep their category_id, so every total follows at once.
 */
class CategoryTreeService
{
    public const TYPES = ['expense', 'personal'];

    /**
     * @return class-string<ExpenseCategory|PersonalExpenseCategory>
     */
    public function modelClass(string $type): string
    {
        return match ($type) {
            'expense' => ExpenseCategory::class,
            'personal' => PersonalExpenseCategory::class,
            default => abort(404),
        };
    }

    public function auditModule(string $type): string
    {
        return $type === 'personal' ? 'personal_expense_category' : 'expense_category';
    }

    /**
     * Why a category may not be moved under the given parent, or null when the move is allowed.
     */
    public function moveError(ExpenseCategory|PersonalExpenseCategory $category, ExpenseCategory|PersonalExpenseCategory|null $newParent, int $userId): ?string
    {
        if ($this->isProtected($category)) {
            return "'{$category->name}' is a special category and stays a main category.";
        }

        if ($category->merged_into_id !== null) {
            return "'{$category->name}' is merged into another category. Bring it back first.";
        }

        if ($newParent === null) {
            return $category->parent_id === null ? "'{$category->name}' is already a main category." : null;
        }

        if ($newParent->getMorphClass() !== $category->getMorphClass()) {
            return 'Choose a category of the same kind.';
        }

        if ($newParent->is($category)) {
            return 'A category cannot be moved under itself.';
        }

        if ($newParent->user_id !== null && (int) $newParent->user_id !== $userId) {
            return 'That category is not available.';
        }

        if ($newParent->parent_id !== null) {
            return "'{$newParent->name}' is a subcategory. Choose a main category (only one level is allowed).";
        }

        if ((int) $newParent->id === (int) $category->parent_id) {
            return "'{$category->name}' is already under '{$newParent->name}'.";
        }

        if ($newParent->is_archived) {
            return "'{$newParent->name}' is archived.";
        }

        if ($this->isProtected($newParent)) {
            return "'{$newParent->name}' is a special category and cannot have subcategories.";
        }

        return null;
    }

    /**
     * Personal "Me" and voluntary categories keep their own place in the list.
     */
    public function isProtected(ExpenseCategory|PersonalExpenseCategory $category): bool
    {
        if ($category instanceof PersonalExpenseCategory) {
            return strcasecmp(trim((string) $category->name), 'Me') === 0;
        }

        return (bool) $category->is_voluntary;
    }

    /**
     * What a move would affect, for the warning shown before confirming.
     *
     * @return array{category: string, new_parent: ?string, result: string, expense_count: int, expense_total: float, subcategories: array<int, string>, statement_count: int, moved_names: array<int, string>}
     */
    public function preview(ExpenseCategory|PersonalExpenseCategory $category, ExpenseCategory|PersonalExpenseCategory|null $newParent, int $userId): array
    {
        $subcategories = $category->children()->whereNull('merged_into_id')->orderBy('name')->pluck('name')->all();
        $categoryIds = [$category->id, ...$category->children()->pluck('id')->all()];
        $expenseQuery = $this->expenseQuery($category, $userId)->whereIn('category_id', $categoryIds);
        $expenseIds = (clone $expenseQuery)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $statementCount = ExpenseStatement::query()
            ->where('user_id', $userId)
            ->where('type', $category instanceof PersonalExpenseCategory ? 'personal' : 'normal')
            ->get(['id', 'category_ids', 'custom_expense_ids'])
            ->filter(fn (ExpenseStatement $statement): bool => array_intersect(array_map('intval', $statement->category_ids ?? []), $categoryIds) !== []
                || array_intersect(array_map('intval', $statement->custom_expense_ids ?? []), $expenseIds) !== [])
            ->count();

        $movedNames = $newParent ? [$category->name, ...$subcategories] : [$category->name];
        $result = $newParent
            ? implode(', ', array_map(fn (string $name): string => $newParent->name.' → '.$name, $movedNames))
            : $category->name.' (main category)';

        return [
            'category' => $category->name,
            'new_parent' => $newParent?->name,
            'result' => $result,
            'expense_count' => count($expenseIds),
            'expense_total' => round((float) (clone $expenseQuery)->sum(DB::raw('amount + gst_amount')), 2),
            'subcategories' => $subcategories,
            'statement_count' => $statementCount,
            'moved_names' => $movedNames,
        ];
    }

    /**
     * Moves the category (and, when it has subcategories, those too: they sit beside it under the new parent).
     */
    public function move(string $type, ExpenseCategory|PersonalExpenseCategory $category, ExpenseCategory|PersonalExpenseCategory|null $newParent): AuditLog
    {
        return DB::transaction(function () use ($type, $category, $newParent): AuditLog {
            $children = $category->children()->get();
            $before = [$category->id => $category->parent_id];
            foreach ($children as $child) {
                $before[$child->id] = $child->parent_id;
            }

            $after = [$category->id => $newParent?->id];
            if ($newParent !== null) {
                foreach ($children as $child) {
                    $after[$child->id] = $newParent->id;
                }
            }

            $this->applyParents($type, $after);

            return AuditService::log(
                module: $this->auditModule($type),
                recordId: $category->id,
                action: 'move',
                oldValues: ['parents' => $this->stringKeys($before)],
                newValues: ['parents' => $this->stringKeys($after)],
                reason: $newParent ? "Moved '{$category->name}' under '{$newParent->name}'" : "Made '{$category->name}' a main category",
            );
        });
    }

    /**
     * Puts the categories of a move back where they were, if nothing has changed since.
     */
    public function undo(string $type, AuditLog $log): ?string
    {
        $after = $log->new_values['parents'] ?? [];
        $before = $log->old_values['parents'] ?? [];
        if ($log->action !== 'move' || $log->module !== $this->auditModule($type) || $after === []) {
            return 'This change cannot be undone.';
        }

        $modelClass = $this->modelClass($type);
        $current = $modelClass::query()->whereIn('id', array_keys($after))->pluck('parent_id', 'id');
        foreach ($after as $id => $parentId) {
            if (! $current->has((int) $id) || (int) $current->get((int) $id) !== (int) $parentId) {
                return 'The categories changed after this move, so it cannot be undone.';
            }
        }

        DB::transaction(function () use ($type, $log, $before, $after): void {
            $this->applyParents($type, $before);
            AuditService::log(
                module: $this->auditModule($type),
                recordId: $log->record_id,
                action: 'move_undo',
                oldValues: ['parents' => $after],
                newValues: ['parents' => $before],
                reason: 'Undo of change #'.$log->id,
            );
            $log->update(['action' => 'move_undone']);
        });

        return null;
    }

    /**
     * Totals by main category, largest first, each with its subcategory lines.
     * A main category's own items show as "<Main> itself" only when it also has subcategory items.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $items
     * @param  callable(mixed): float  $amountOf
     * @return Collection<string, array{count: int, total: float, share: float, subcategories: array<string, array{count: int, total: float}>}>
     */
    public function breakdown(Collection $items, float $grandTotal, callable $amountOf, string $uncategorized = 'No category'): Collection
    {
        return $items
            ->groupBy(fn ($item): string => $item->category?->mainName() ?? $uncategorized)
            ->map(function (Collection $group, string $mainName) use ($grandTotal, $amountOf): array {
                $sum = round($group->sum($amountOf), 2);
                $bySub = $group->groupBy(fn ($item): string => $item->category?->isSubcategory() ? $item->category->name : '')
                    ->map(fn (Collection $subGroup): array => ['count' => $subGroup->count(), 'total' => round($subGroup->sum($amountOf), 2)]);

                $subcategories = [];
                if ($bySub->keys()->filter()->isNotEmpty()) {
                    foreach ($bySub->sortByDesc('total') as $subName => $subData) {
                        $subcategories[$subName === '' ? $mainName.' itself' : $subName] = $subData;
                    }
                }

                return [
                    'count' => $group->count(),
                    'total' => $sum,
                    'share' => $grandTotal > 0 ? round($sum / $grandTotal * 100, 1) : 0.0,
                    'subcategories' => $subcategories,
                ];
            })
            ->sortByDesc('total');
    }

    /**
     * @param  array<int|string, int|null>  $parents
     */
    private function applyParents(string $type, array $parents): void
    {
        $modelClass = $this->modelClass($type);
        foreach ($parents as $id => $parentId) {
            $modelClass::query()->whereKey((int) $id)->update(['parent_id' => $parentId === null ? null : (int) $parentId]);
        }
    }

    /**
     * JSON keeps integer keys as a list when they are sequential, so store them as strings.
     *
     * @param  array<int, int|null>  $parents
     * @return array<string, int|null>
     */
    private function stringKeys(array $parents): array
    {
        $result = [];
        foreach ($parents as $id => $parentId) {
            $result[(string) $id] = $parentId;
        }

        return $result;
    }

    private function expenseQuery(ExpenseCategory|PersonalExpenseCategory $category, int $userId): Builder
    {
        return $category instanceof PersonalExpenseCategory
            ? PersonalExpense::query()->where('user_id', $userId)
            : Expense::query()->where('user_id', $userId)->whereNull('parent_id');
    }

    /**
     * The colour of the nth subcategory of a main category: a lighter or darker shade of the main's colour.
     */
    public function shade(string $hex, int $index): string
    {
        $steps = [[255, 0.30], [0, 0.22], [255, 0.55], [0, 0.40], [255, 0.72], [0, 0.55]];
        [$target, $amount] = $steps[$index % count($steps)];
        $hex = ltrim($hex, '#');

        return '#'.collect(str_split($hex, 2))
            ->map(fn (string $channel): string => str_pad(dechex((int) round(hexdec($channel) + ($target - hexdec($channel)) * $amount)), 2, '0', STR_PAD_LEFT))
            ->implode('');
    }

    /**
     * Gives every subcategory that follows its main category the colour its link asks for.
     */
    public function syncLinkedColors(ExpenseCategory|PersonalExpenseCategory $main): void
    {
        $main->children()->orderBy('id')->get()->each(function (ExpenseCategory|PersonalExpenseCategory $child, int $index) use ($main): void {
            $color = match ($child->color_link) {
                'same' => $main->color,
                'shade' => $this->shade($main->color ?? '#6366f1', $index),
                default => null,
            };

            if ($color !== null && $child->color !== $color) {
                $child->update(['color' => $color]);
            }
        });
    }
}
