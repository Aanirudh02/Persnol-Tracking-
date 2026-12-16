<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment of a friend split. A negative amount is extra money that was returned.
 */
class EntryPayment extends Model
{
    public const I_PAID = 'i_paid_friend';

    public const FRIEND_PAID = 'friend_paid_me';

    protected $fillable = [
        'user_id',
        'friend_split_id',
        'direction',
        'amount',
        'paid_on',
        'payment_method',
        'notes',
        'in_register',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_on' => 'date',
        'in_register' => 'boolean',
    ];

    public function friendSplit(): BelongsTo
    {
        return $this->belongsTo(FriendSplit::class);
    }

    /**
     * True when the money came to me (the friend paid, or returned what I paid extra).
     */
    public function isMoneyIn(): bool
    {
        return ($this->direction === self::FRIEND_PAID) === ((float) $this->amount >= 0);
    }

    public function registerLabel(): string
    {
        $split = $this->friendSplit;
        $name = $split?->friend?->name ?? 'Friend';

        return ($this->isMoneyIn() ? 'From ' : 'To ').$name.' for split: '.($split?->description ?: 'Split');
    }
}
