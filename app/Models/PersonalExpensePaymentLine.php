<?php

namespace App\Models;

use Database\Factories\PersonalExpensePaymentLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One method of a personal expense paid with more than one method. `amount` is what that
 * method really paid (given less change); `change_received` is the change that came back on it.
 */
class PersonalExpensePaymentLine extends Model
{
    /** @use HasFactory<PersonalExpensePaymentLineFactory> */
    use HasFactory;

    protected $fillable = ['personal_expense_id', 'payment_method', 'amount', 'change_received', 'position'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'change_received' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    public function personalExpense(): BelongsTo
    {
        return $this->belongsTo(PersonalExpense::class);
    }
}
