<?php

namespace App\Models\Concerns;

use App\Services\CategoryTabsService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filters shared by the normal and personal expense lists.
 */
trait ListedByDescription
{
    /**
     * Description contains the text, in any letter case (the same on MySQL and Postgres).
     */
    public function scopeDescribedAs(Builder $query, ?string $text): void
    {
        $text = mb_strtolower(trim((string) $text));
        if ($text !== '') {
            $query->whereRaw('LOWER('.$this->qualifyColumn('description').') LIKE ?', ['%'.$text.'%']);
        }
    }

    /**
     * A category with its subcategories, one subcategory, or CategoryTabsService::NO_CATEGORY.
     */
    public function scopeInCategory(Builder $query, mixed $categoryId): void
    {
        if (blank($categoryId)) {
            return;
        }

        if ($categoryId === CategoryTabsService::NO_CATEGORY) {
            $query->whereNull('category_id');

            return;
        }

        $categoryModel = $this->category()->getRelated();
        $query->whereIn('category_id', $categoryModel::idsWithSubcategories((int) $categoryId));
    }
}
