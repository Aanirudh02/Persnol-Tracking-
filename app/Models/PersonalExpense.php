<?php

namespace App\Models;

use App\Models\Concerns\FollowsMergedCategory;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasMoneyBack;
use App\Models\Concerns\JoinsRecurring;
use App\Models\Concerns\ListedByDescription;
use App\Services\PersonalCopyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PersonalExpense extends Model
{
    use FollowsMergedCategory, HasAttachments, HasMoneyBack, JoinsRecurring, ListedByDescription, SoftDeletes;

    protected $fillable = [
        'user_id',
        'category_id',
        'expense_id',
        'personal_expense_group_id',
        'amount',
        'gst_amount',
        'change_received',
        'change_method',
        'pay_back_expected_from',
        'pay_back_expected_amount',
        'date',
        'time',
        'description',
        'payment_method',
        'done_by',
        'done_to',
        'notes',
        'receipt_image',
        'is_voluntary',
        'is_archived',
        'classification',
        'credit_debt_id',
        'is_closed',
        'closed_at',
        'closed_reason',
        'recurring_mark_id',
        'amount_change_note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'change_received' => 'decimal:2',
        'pay_back_expected_amount' => 'decimal:2',
        'date' => 'date',
        'is_voluntary' => 'boolean',
        'is_archived' => 'boolean',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];

    protected function moneyBackForeignKey(): string
    {
        return 'personal_expense_id';
    }

    /**
     * The credit this personal expense was filed from.
     */
    public function creditDebt(): BelongsTo
    {
        return $this->belongsTo(CreditDebt::class);
    }

    /**
     * Credit payments that were filed as this personal expense.
     */
    public function creditDebtPayments(): HasMany
    {
        return $this->hasMany(CreditDebtPayment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PersonalExpenseCategory::class, 'category_id');
    }

    public function personalExpenseGroup(): BelongsTo
    {
        return $this->belongsTo(PersonalExpenseGroup::class, 'personal_expense_group_id');
    }

    public function linkedExpense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    /**
     * "Pay with more than one method": what each method really paid, in the order entered.
     */
    public function paymentLines(): HasMany
    {
        return $this->hasMany(PersonalExpensePaymentLine::class)->orderBy('position');
    }

    /**
     * The payment lines in the notes format normal expenses use for one record paid several
     * ways ("Payment breakdown: UPI ₹300.00, Cash ₹200.00"), which the Daily Cash Register reads.
     */
    public function paymentBreakdownNote(): ?string
    {
        $lines = $this->paymentLines;

        if ($lines->isEmpty()) {
            return null;
        }

        return 'Payment breakdown: '.$lines
            ->map(fn (PersonalExpensePaymentLine $line): string => $line->payment_method.' ₹'.number_format((float) $line->amount, 2))
            ->implode(', ');
    }

    /**
     * Mark this personal expense as settled and closed.
     *
     * @param  string  $reason  'manual' or 'debt_closed' (closed automatically with its debt)
     */
    public function markClosed(string $reason = 'manual'): void
    {
        $this->update(['is_closed' => true, 'closed_at' => now(), 'closed_reason' => $reason]);
    }

    public function reopen(): void
    {
        $this->update(['is_closed' => false, 'closed_at' => null, 'closed_reason' => null]);
    }

    /**
     * Record (or refresh) this personal expense in main expenses so the Daily Cash Register sees it.
     * The copy gets its category when it is made and when the personal category changes; otherwise
     * a category given to the copy itself is left alone.
     */
    public function syncLinkedNormalExpense(bool $categoryChanged = false): Expense
    {
        $categoryName = $this->category?->name ?? 'Personal';
        $copy = $this->linkedExpense;
        $category = ! $copy || $categoryChanged || $copy->category_id === null
            ? ['category_id' => app(PersonalCopyService::class)->normalCategoryFor($this->category, $this->user_id)->id]
            : [];

        $values = [
            ...$category,
            'amount' => $this->amount,
            'gst_amount' => $this->gst_amount,
            'date' => $this->date->toDateString(),
            'time' => $this->time ?: now()->format('H:i'),
            'description' => '[Personal] '.($this->description ?: $categoryName),
            'payment_method' => $this->payment_method ?: 'Cash',
            'change_received' => $this->change_received,
            'change_method' => $this->change_method,
            // Paid several ways: one record, "UPI + Cash" plus the breakdown line, like normal expenses
            'notes' => $this->paymentBreakdownNote()
                ? trim(Expense::withoutPaymentBreakdown((string) $this->notes).'
'.$this->paymentBreakdownNote())
                : $this->notes,
            'is_voluntary' => $this->is_voluntary,
        ];

        if ($this->linkedExpense) {
            $this->linkedExpense->update($values);

            return $this->linkedExpense;
        }

        $dayRecord = DailyRecord::forUserOnDate($this->user_id, $this->date);

        $expense = Expense::create([
            ...$values,
            'user_id' => $this->user_id,
            'daily_record_id' => $dayRecord->id,
        ]);

        $this->update(['expense_id' => $expense->id]);

        // Refunds and paid back recorded before the link now reach the main expense and register too
        $this->moneyBacks()->update(['expense_id' => $expense->id]);

        return $expense;
    }

    public function totalAmount(): float
    {
        return (float) $this->amount + (float) ($this->gst_amount ?? 0);
    }
}
