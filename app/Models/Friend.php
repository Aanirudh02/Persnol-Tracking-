<?php

namespace App\Models;

use App\Services\FriendBalanceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Friend extends Model
{
    protected $fillable = ['user_id', 'name', 'role', 'phone', 'email', 'date_of_birth', 'notes'];

    protected $casts = [
        'date_of_birth' => 'date',
    ];

    public function isFriend(): bool
    {
        return ($this->role ?? 'Friend') === 'Friend';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FriendTransaction::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    public function creditDebts(): HasMany
    {
        return $this->hasMany(CreditDebt::class);
    }

    public function friendSplits(): HasMany
    {
        return $this->hasMany(FriendSplit::class);
    }

    /**
     * True when anything points at this person, so deleting them would lose or orphan it.
     */
    public function hasRecords(): bool
    {
        return $this->friendSplits()->exists()
            || $this->creditDebts()->exists()
            || $this->settlements()->exists()
            || Expense::withTrashed()
                ->where(fn ($query) => $query->where('paid_by_friend_id', $this->id)->orWhere('split_with_friend_id', $this->id))
                ->exists();
    }

    /**
     * Calculate financial balance with this friend.
     */
    public function getBalance(): array
    {
        return app(FriendBalanceService::class)->forFriend($this);
    }
}
