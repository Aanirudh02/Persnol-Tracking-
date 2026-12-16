<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One level of subcategories (Category → Subcategory) through a nullable parent_id.
 * An expense keeps a single category_id, so moving a category only changes its parent_id.
 */
trait HasSubcategories
{
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(static::class, 'merged_into_id');
    }

    /**
     * The category that holds this one's expenses now: itself, or the last one it was merged into.
     */
    public function mergeTarget(): static
    {
        $category = $this;
        $seen = [];
        while ($category->merged_into_id !== null && ! in_array($category->id, $seen, true) && $category->mergedInto) {
            $seen[] = $category->id;
            $category = $category->mergedInto;
        }

        return $category;
    }

    /**
     * The categories a user can pick: their own and the shared ones, without archived ones.
     */
    public function scopeSelectableFor(Builder $query, int $userId): Builder
    {
        return $query
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('user_id'))->orWhere($this->qualifyColumn('user_id'), $userId))
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('is_archived'))->orWhere($this->qualifyColumn('is_archived'), false))
            ->orderBy($this->qualifyColumn('name'));
    }

    public function isSubcategory(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * The main category this category counts under: its parent, or itself.
     */
    public function mainCategory(): static
    {
        return $this->parent_id !== null && $this->parent ? $this->parent : $this;
    }

    /**
     * Name of the main category, used to group totals.
     */
    public function mainName(): string
    {
        return $this->mainCategory()->name;
    }

    /**
     * "Family → Medicines" for a subcategory, "Family" for a main category.
     */
    public function getLabelAttribute(): string
    {
        return $this->parent_id !== null && $this->parent
            ? $this->parent->name.' → '.$this->name
            : (string) $this->name;
    }

    /**
     * Dropdown text: subcategories are indented under their main category.
     */
    public function getOptionLabelAttribute(): string
    {
        return $this->parent_id !== null ? '— '.$this->name : (string) $this->name;
    }

    /**
     * Orders categories as a tree: each main category followed by its subcategories.
     * Subcategories whose main category is not in the list are kept at the end.
     *
     * @param  Collection<int, static>  $categories
     * @return Collection<int, static>
     */
    public static function inTreeOrder(Collection $categories): Collection
    {
        $byName = fn ($category) => mb_strtolower((string) $category->name);
        $mains = $categories->whereNull('parent_id')->sortBy($byName)->values();
        $childrenByParent = $categories->whereNotNull('parent_id')->sortBy($byName)->groupBy('parent_id');

        $ordered = collect();
        foreach ($mains as $main) {
            $ordered->push($main);
            foreach ($childrenByParent->pull($main->id, collect()) as $child) {
                $ordered->push($child);
            }
        }

        return $ordered->concat($childrenByParent->flatten(1))->values();
    }

    /**
     * The given category ids plus the ids of their subcategories, for filters.
     *
     * @param  array<int, int|string>|int|string|null  $ids
     * @return array<int, int>
     */
    public static function idsWithSubcategories(array|int|string|null $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if ($ids === []) {
            return [];
        }

        $childIds = static::query()->whereIn('parent_id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([...$ids, ...$childIds]));
    }
}
