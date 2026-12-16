<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use Illuminate\Support\Collection;

/**
 * Which normal category the "[Personal] ..." copy of a personal expense goes under. Normal and
 * personal categories are separate lists, matched by main and subcategory name.
 */
class PersonalCopyService
{
    public function __construct(private CategoryTreeService $tree) {}

    /**
     * My own or a shared normal category with the same names, following merges. One is created only
     * when there is none, under the same main category when that exists.
     */
    public function normalCategoryFor(?PersonalExpenseCategory $category, int $userId): ExpenseCategory
    {
        $category = $category?->mergeTarget();
        $mainName = $category?->mainName() ?? 'Personal';
        $subName = $category?->isSubcategory() ? $category->name : null;

        if ($subName === null) {
            return $this->mainNamed($mainName, $userId);
        }

        $named = $this->named($subName, $userId);
        $main = $named->isEmpty() ? null : $this->findMain($mainName, $userId);
        $same = $named->first(fn (ExpenseCategory $candidate): bool => $candidate->parent_id !== null
            && (($main !== null && (int) $candidate->parent_id === (int) $main->id)
                || mb_strtolower((string) $candidate->parent?->name) === mb_strtolower($mainName)));
        if ($same !== null) {
            return $same->mergeTarget();
        }

        // Normal category names are unique across the list, so a name in use elsewhere is reused
        if ($named->isNotEmpty()) {
            return $named->first()->mergeTarget();
        }

        $main = $this->mainNamed($mainName, $userId);
        if ($this->tree->isProtected($main)) {
            return $main;
        }

        return ExpenseCategory::create([
            'user_id' => $userId,
            'parent_id' => $main->id,
            'name' => $subName,
            'color' => $this->tree->shade($main->color ?? '#6366f1', $main->children()->count()),
            'color_link' => 'shade',
            'icon' => $main->icon,
        ]);
    }

    private function findMain(string $name, int $userId): ?ExpenseCategory
    {
        $named = $this->named($name, $userId);
        $found = $named->firstWhere('parent_id', null);

        return $found?->mergeTarget()->mainCategory();
    }

    private function mainNamed(string $name, int $userId): ExpenseCategory
    {
        $named = $this->named($name, $userId);
        $found = $named->firstWhere('parent_id', null) ?? $named->first();

        return $found?->mergeTarget() ?? ExpenseCategory::create([
            'user_id' => $userId,
            'name' => $name,
            'icon' => 'user',
            'color' => '#3b82f6',
            'is_archived' => false,
        ]);
    }

    /**
     * My own categories first, then shared ones; ones in use before archived ones.
     *
     * @return Collection<int, ExpenseCategory>
     */
    private function named(string $name, int $userId): Collection
    {
        return ExpenseCategory::query()
            ->with('parent')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->orderBy('id')
            ->get()
            ->sortBy(fn (ExpenseCategory $category): array => [
                $category->is_archived && $category->merged_into_id === null ? 1 : 0,
                $category->user_id === null ? 1 : 0,
                $category->id,
            ])
            ->values();
    }
}
