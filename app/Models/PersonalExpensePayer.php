<?php

namespace App\Models;

use Database\Factories\PersonalExpensePayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person who paid a part of a personal expense: what they gave, and the change that went back to them.
 */
class PersonalExpensePayer extends Model
{
    /** @use HasFactory<PersonalExpensePayerFactory> */
    use HasFactory;

    public const ME = 'Me';

    protected $fillable = ['personal_expense_id', 'name', 'amount_given', 'change_back', 'payment_method', 'position'];

    protected function casts(): array
    {
        return ['amount_given' => 'decimal:2', 'change_back' => 'decimal:2', 'position' => 'integer'];
    }

    public function personalExpense(): BelongsTo
    {
        return $this->belongsTo(PersonalExpense::class);
    }

    public function isMe(): bool
    {
        return strcasecmp(trim($this->name), self::ME) === 0;
    }

    /**
     * What this person really paid.
     */
    public function paid(): float
    {
        return round((float) $this->amount_given - (float) $this->change_back, 2);
    }
}
