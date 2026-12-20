<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Which expenses count in a total. Every page that shows "spent" uses this, so the Dashboard, Finance Hub,
 * Analytics, reports and limits always agree.
 */
trait CountsInTotals
{
    /**
     * What this person spent: not voluntary, not settled, not archived, not in an archived category,
     * and not a part of another expense.
     */
    public function scopeCountedFor(Builder $query, int $userId): Builder
    {
        return $query->liveFor($userId)
            ->where($this->qualifyColumn('is_voluntary'), false)
            ->where($this->qualifyColumn('is_closed'), false);
    }

    /**
     * Voluntary spending, which has its own number and is never in the total.
     */
    public function scopeVoluntaryFor(Builder $query, int $userId): Builder
    {
        return $query->liveFor($userId)
            ->where($this->qualifyColumn('is_voluntary'), true)
            ->where($this->qualifyColumn('is_closed'), false);
    }

    /**
     * Settled expenses, named next to a total that leaves them out.
     */
    public function scopeSettledFor(Builder $query, int $userId): Builder
    {
        return $query->liveFor($userId)
            ->where($this->qualifyColumn('is_voluntary'), false)
            ->where($this->qualifyColumn('is_closed'), true);
    }

    /**
     * This person's own expenses without archived ones. An archived category counts like a deleted one.
     */
    public function scopeLiveFor(Builder $query, int $userId): Builder
    {
        return $query->where($this->qualifyColumn('user_id'), $userId)
            ->when($this->isFillable('parent_id'), fn (Builder $query) => $query->whereNull($this->qualifyColumn('parent_id')))
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('is_archived'))->orWhere($this->qualifyColumn('is_archived'), false))
            ->inLiveCategory();
    }

    public function scopeInLiveCategory(Builder $query): Builder
    {
        $categories = $this->category()->getRelated();

        return $query->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('category_id'))
            ->orWhereNotIn($this->qualifyColumn('category_id'), $categories->newQuery()->where('is_archived', true)->select($categories->getKeyName())));
    }

    /**
     * Why this expense is not in the total, in a few words. Null when it counts.
     */
    public function notCountedBecause(): ?string
    {
        return match (true) {
            $this->parent_id !== null => 'part of another expense',
            (bool) $this->is_archived => 'archived',
            (bool) $this->category?->is_archived => 'in an archived category',
            (bool) $this->is_closed => 'settled',
            (bool) $this->is_voluntary => 'voluntary',
            default => null,
        };
    }
}
