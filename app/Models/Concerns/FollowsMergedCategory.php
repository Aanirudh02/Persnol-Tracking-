<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * An expense saved with a merged category goes to the category that took its place. Several features pick
 * a category by name ("Snacks", "Petrol", "Debt Repayment"), so this one check covers them all.
 */
trait FollowsMergedCategory
{
    public static function bootFollowsMergedCategory(): void
    {
        static::saving(function (Model $item): void {
            if ($item->category_id === null || ! $item->isDirty('category_id')) {
                return;
            }

            $category = $item->category()->getRelated()->newQuery()->find($item->category_id);
            $target = $category?->mergeTarget();
            if ($target === null || $target->is($category) || ($target->user_id !== null && (int) $target->user_id !== (int) $item->user_id)) {
                return;
            }

            $item->category_id = $target->id;
            $item->unsetRelation('category');
        });
    }
}
