<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use Illuminate\Support\Collection;

/**
 * The category tabs above the normal and personal expense lists: All, one tab per main category that has
 * entries (highest amount first), and the subcategories of the chosen one.
 *
 * @phpstan-type Tab array{id: int|string, name: string, color: ?string, count: int, amount: float}
 */
class CategoryTabsService
{
    /** category_id of the tab with entries that have no category. */
    public const NO_CATEGORY = 'none';

    /**
     * @param  class-string<ExpenseCategory|PersonalExpenseCategory>  $categoryClass
     * @param  array<int|string, int|string>  $counts  entries by category id ('' = no category)
     * @param  array<int|string, float|string>  $amounts  amount by category id ('' = no category)
     * @return array{all: array{count: int, amount: float}, mains: Collection<int, Tab>, subs: Collection<int, Tab>, main: int|string|null, selected: int|string|null}
     */
    public function build(string $categoryClass, array $counts, array $amounts, mixed $selected): array
    {
        $noCategory = self::NO_CATEGORY;
        $ids = array_filter(array_unique([...array_keys($counts), ...array_keys($amounts), (int) $selected]));
        $categories = $categoryClass::query()->with('parent')->whereIn('id', $ids)->get()->keyBy('id');

        $selectedCategory = $selected === $noCategory ? null : $categories->get((int) $selected);
        $mainId = $selected === $noCategory ? $noCategory : $selectedCategory?->mainCategory()->id;

        $mains = [];
        $subs = [];
        foreach (array_unique([...array_keys($counts), ...array_keys($amounts)]) as $id) {
            $count = (int) ($counts[$id] ?? 0);
            $amount = (float) ($amounts[$id] ?? 0);
            $category = $categories->get((int) $id);
            $main = $category?->mainCategory();
            $key = $main->id ?? $noCategory;

            $mains[$key] ??= ['id' => $key, 'name' => $main->name ?? 'No category', 'color' => $main->color ?? null, 'count' => 0, 'amount' => 0.0];
            $mains[$key]['count'] += $count;
            $mains[$key]['amount'] += $amount;

            if ($category && $key === $mainId && $category->id !== $mainId) {
                $subs[] = ['id' => $category->id, 'name' => $category->name, 'color' => $category->color, 'count' => $count, 'amount' => $amount];
            }
        }

        $ordered = fn (array $tabs): Collection => collect($tabs)
            ->filter(fn (array $tab): bool => $tab['count'] > 0)
            ->map(fn (array $tab): array => [...$tab, 'amount' => round($tab['amount'], 2)])
            ->sortBy([['amount', 'desc'], ['name', 'asc']])
            ->values();

        return [
            'all' => ['count' => (int) array_sum($counts), 'amount' => round((float) array_sum($amounts), 2)],
            'mains' => $ordered($mains),
            'subs' => $ordered($subs),
            'main' => $mainId,
            'selected' => $selected === $noCategory ? $noCategory : $selectedCategory?->id,
        ];
    }
}
