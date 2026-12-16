<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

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

    /**
     * Counted cost less refunds and money paid back (Phase 2.5b): a statement totals net cost.
     * Archived items, and settled normal ones, are not counted.
     *
     * @param  Builder<Expense>|Builder<PersonalExpense>  $query
     */
    public static function countedNetSum(Builder $query, string $type): float
    {
        $query->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
        if ($type === 'normal') {
            $query->where('is_closed', false);
        }

        $cost = (float) (clone $query)->sum(DB::raw('amount + gst_amount'));
        $back = (float) MoneyBack::query()
            ->whereIn($type === 'normal' ? 'expense_id' : 'personal_expense_id', (clone $query)->reorder()->select($query->getModel()->getTable().'.id'))
            ->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)
            ->sum('amount');

        return round($cost - $back, 2);
    }

    /**
     * The title of the next statement when none is typed.
     */
    public static function nextTitle(int $userId, string $type): string
    {
        $count = self::query()->where('user_id', $userId)->where('type', $type)->count() + 1;

        return ucfirst($type).' Expense Statement #'.$count.' ('.now()->format('M Y').')';
    }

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
