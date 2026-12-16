<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FriendSplit extends Model
{
    protected $fillable = [
        'user_id',
        'friend_id',
        'expense_id',
        'legacy_friend_transaction_id',
        'description',
        'date',
        'payment_method',
        'total_amount',
        'my_share',
        'friend_share',
        'paid_by_me_amount',
        'paid_by_friend_amount',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'total_amount' => 'decimal:2',
        'my_share' => 'decimal:2',
        'friend_share' => 'decimal:2',
        'paid_by_me_amount' => 'decimal:2',
        'paid_by_friend_amount' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function friend(): BelongsTo
    {
        return $this->belongsTo(Friend::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EntryPayment::class);
    }

    /**
     * 1 when the friend owes me for this split, -1 when I owe the friend, 0 when each paid their own share.
     */
    public function owedSign(): int
    {
        return $this->netAmount() <=> 0.0;
    }

    /**
     * What was paid towards this split, in the direction it is owed.
     */
    public function paidAmount(): float
    {
        $friendPaid = (float) $this->payments->sum(fn (EntryPayment $payment): float => $payment->direction === EntryPayment::FRIEND_PAID
            ? (float) $payment->amount
            : -(float) $payment->amount);

        return round($this->owedSign() < 0 ? -$friendPaid : $friendPaid, 2);
    }

    /**
     * Still open for this split after its payments: above 0 the friend owes me, below 0 I owe the friend.
     */
    public function openNetAmount(): float
    {
        return $this->owedSign() < 0
            ? round($this->netAmount() + $this->paidAmount(), 2)
            : round($this->netAmount() - $this->paidAmount(), 2);
    }

    public function remaining(): float
    {
        return round(max(0, abs($this->netAmount()) - $this->paidAmount()), 2);
    }

    public function extraPaid(): float
    {
        return round(max(0, $this->paidAmount() - abs($this->netAmount())), 2);
    }

    public function netAmount(): float
    {
        return round((float) $this->paid_by_me_amount - (float) $this->my_share, 2);
    }

    public function paymentMode(): string
    {
        $paidByMe = round((float) $this->paid_by_me_amount, 2);
        $paidByFriend = round((float) $this->paid_by_friend_amount, 2);

        if ($paidByMe > 0 && $paidByFriend > 0) {
            return 'split';
        }

        return $paidByMe > 0 ? 'me' : 'friend';
    }
}
