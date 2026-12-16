<?php

namespace App\Models;

use App\Services\FriendBalanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Friend extends Model
{
    protected $fillable = ['user_id', 'name', 'role', 'is_one_time', 'phone', 'email', 'date_of_birth', 'notes'];

    protected $casts = [
        'date_of_birth' => 'date',
        'is_one_time' => 'boolean',
    ];

    /**
     * The people a dropdown offers: saved ones, plus the ids a record already uses.
     *
     * @param  Builder<Friend>  $query
     * @param  array<int, int|null>  $keepIds
     */
    public function scopeListedFor(Builder $query, int $userId, array $keepIds = []): void
    {
        $query->where('user_id', $userId)
            ->where(fn (Builder $query) => $query->where('is_one_time', false)->orWhereIn('id', array_filter($keepIds)))
            ->orderBy('name');
    }

    /**
     * Name with "(one-time)" where a saved friend could have the same name.
     */
    public function listName(): string
    {
        return $this->name.($this->is_one_time ? ' (one-time)' : '');
    }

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
