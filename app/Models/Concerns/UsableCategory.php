<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Whose categories someone sees and may pick: their own and the shared ones (no user_id). The lists showed
 * everybody's before, so a category of another person stays usable for who has entries in it already.
 * The model names the entries in USED_IN.
 */
trait UsableCategory
{
    public function scopeUsableBy(Builder $query, int $userId): Builder
    {
        return $query->where(function (Builder $query) use ($userId): void {
            $query->whereNull($this->qualifyColumn('user_id'))->orWhere($this->qualifyColumn('user_id'), $userId);
            foreach (static::USED_IN as $entries) {
                $query->orWhereIn($this->getQualifiedKeyName(), $entries::query()->withoutGlobalScopes()->where('user_id', $userId)->whereNotNull('category_id')->select('category_id'));
            }
        });
    }

    /**
     * The rule for a category_id in a form.
     */
    public static function usableRule(int $userId): In
    {
        return Rule::in(static::query()->usableBy($userId)->pluck('id'));
    }
}
