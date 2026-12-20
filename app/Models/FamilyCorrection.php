<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The money a family member really had on a day. FamilyMoneyService works out the difference, it is not saved:
 * something forgotten before that day and added later makes the difference smaller.
 */
class FamilyCorrection extends Model
{
    protected $fillable = ['user_id', 'family_member_id', 'date', 'amount', 'counted_at', 'notes'];

    protected $casts = ['date' => 'date', 'amount' => 'decimal:2', 'counted_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'family_member_id');
    }
}
