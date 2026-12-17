<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * An expense saved with an amount that is not exact. It counts like any expense, is marked "Approx", and is
 * changed only in the Approximation section until its real amount replaces it (ApproximateExpenseService).
 */
trait CanBeApproximate
{
    public function initializeCanBeApproximate(): void
    {
        $this->mergeFillable(['is_approximate', 'approx_amount']);
        $this->mergeCasts(['is_approximate' => 'boolean', 'approx_amount' => 'decimal:2']);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeApproximate(Builder $query, int $userId): void
    {
        $query->where($this->qualifyColumn('user_id'), $userId)->where($this->qualifyColumn('is_approximate'), true);
    }

    /**
     * Real expenses that took the place of an approximate one.
     *
     * @param  Builder<static>  $query
     */
    public function scopeMadeReal(Builder $query, int $userId): void
    {
        $query->where($this->qualifyColumn('user_id'), $userId)
            ->where($this->qualifyColumn('is_approximate'), false)
            ->whereNotNull($this->qualifyColumn('approx_amount'));
    }
}
