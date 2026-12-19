<?php

namespace App\Models;

use Database\Factories\SpendingLimitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A limit for one day, week or month (is_single), or for every one from starts_on. No amount means no limit.
 * The rules are in SpendingLimitService.
 */
class SpendingLimit extends Model
{
    /** @use HasFactory<SpendingLimitFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'book', 'category_id', 'period', 'is_single', 'starts_on', 'amount'];

    protected $casts = ['category_id' => 'integer', 'is_single' => 'boolean', 'starts_on' => 'date', 'amount' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
