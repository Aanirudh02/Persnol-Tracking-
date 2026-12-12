<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseStatement extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'title',
        'type',
        'period_type',
        'start_date',
        'end_date',
        'category_ids',
        'custom_expense_ids',
        'excluded_expense_ids',
        'total_amount',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'category_ids' => 'array',
        'custom_expense_ids' => 'array',
        'excluded_expense_ids' => 'array',
        'total_amount' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPersonal(): bool
    {
        return $this->type === 'personal';
    }

    public function isNormal(): bool
    {
        return $this->type === 'normal';
    }

    /**
     * Why an item is listed but not counted, matching the totals on its own page: the
     * Expenses page leaves out closed and archived items, the Personal Expenses page
     * leaves out archived items. Null when the item is counted.
     */
    public function notCountedReason(Expense|PersonalExpense $item): ?string
    {
        if ($item->is_archived) {
            return 'Archived';
        }
        if ($this->isNormal() && $item->is_closed) {
            return 'Settled';
        }

        return null;
    }
}
