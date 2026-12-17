<?php

namespace App\Models;

use Database\Factories\FamilyMoveFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cash that went from one family member to another. An empty member is the user; "Outside" is money
 * coming into the family, like a salary or pension. It is not an income or an expense unless one is linked.
 */
class FamilyMove extends Model
{
    /** @use HasFactory<FamilyMoveFactory> */
    use HasFactory;

    public const ME = 'Me';

    public const OUTSIDE = 'Outside';

    protected $fillable = [
        'user_id', 'date', 'from_member_id', 'to_member_id', 'is_from_outside', 'amount', 'payment_method', 'notes', 'returns_move_id', 'income_id', 'expense_id',
    ];

    protected $casts = ['date' => 'date', 'amount' => 'decimal:2', 'is_from_outside' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'from_member_id')->withTrashed();
    }

    public function toMember(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'to_member_id')->withTrashed();
    }

    /**
     * The move this one gives back.
     */
    public function returnsMove(): BelongsTo
    {
        return $this->belongsTo(self::class, 'returns_move_id');
    }

    public function givenBack(): HasMany
    {
        return $this->hasMany(self::class, 'returns_move_id');
    }

    public function income(): BelongsTo
    {
        return $this->belongsTo(Income::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function giver(): string
    {
        return $this->is_from_outside ? self::OUTSIDE : ($this->fromMember?->name ?? self::ME);
    }

    public function taker(): string
    {
        return $this->toMember?->name ?? self::ME;
    }

    public function isFromMe(): bool
    {
        return ! $this->is_from_outside && $this->from_member_id === null;
    }

    public function isToMe(): bool
    {
        return $this->to_member_id === null;
    }

    public function notGivenBack(): float
    {
        return round(max(0, (float) $this->amount - (float) $this->givenBack->sum('amount')), 2);
    }
}
