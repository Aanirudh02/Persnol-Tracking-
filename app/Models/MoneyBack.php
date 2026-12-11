<?php

namespace App\Models;

use Database\Factories\MoneyBackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money that comes back: never an expense and never an income.
 * - given_back: part of an income handed back (money out of the wallet that day).
 * - refund: money back on an expense, for example a returned item (money in that day).
 * - paid_back: someone pays you back for an expense (money in that day).
 *
 * A row linked to an income or a main expense moves the Daily Cash Register. A refund or
 * paid back on a personal expense that is linked to a main expense carries both ids.
 */
class MoneyBack extends Model
{
    /** @use HasFactory<MoneyBackFactory> */
    use HasFactory;

    public const KIND_GIVEN_BACK = 'given_back';

    public const KIND_REFUND = 'refund';

    public const KIND_PAID_BACK = 'paid_back';

    /** @var array<string, string> */
    public const KIND_LABELS = [
        self::KIND_GIVEN_BACK => 'Given back',
        self::KIND_REFUND => 'Refund',
        self::KIND_PAID_BACK => 'Paid back',
    ];

    protected $fillable = [
        'user_id',
        'kind',
        'income_id',
        'expense_id',
        'personal_expense_id',
        'amount',
        'payment_method',
        'date',
        'time',
        'person',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function income(): BelongsTo
    {
        return $this->belongsTo(Income::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function personalExpense(): BelongsTo
    {
        return $this->belongsTo(PersonalExpense::class);
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind] ?? ucfirst(str_replace('_', ' ', (string) $this->kind));
    }

    /**
     * Given back takes money out of the wallet; refund and paid back bring it in.
     */
    public function isMoneyOut(): bool
    {
        return $this->kind === self::KIND_GIVEN_BACK;
    }

    public function getTimeAttribute(?string $value): ?string
    {
        return $value ? substr($value, 0, 5) : null;
    }
}
