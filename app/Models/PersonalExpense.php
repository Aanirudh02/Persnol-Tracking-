<?php

namespace App\Models;

use App\Models\Concerns\CanBeApproximate;
use App\Models\Concerns\FollowsMergedCategory;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasMoneyBack;
use App\Models\Concerns\JoinsRecurring;
use App\Models\Concerns\ListedByDescription;
use App\Services\PersonalCopyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class PersonalExpense extends Model
{
    use CanBeApproximate, FollowsMergedCategory, HasAttachments, HasMoneyBack, JoinsRecurring, ListedByDescription, SoftDeletes;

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
        'adjusts_register',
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
        'adjusts_register' => 'boolean',
    ];

    /**
     * The entries in this person's personal totals: not voluntary, not archived.
     */
    public function scopeCountedFor(Builder $query, int $userId): Builder
    {
        return $query->where($this->qualifyColumn('user_id'), $userId)
            ->where($this->qualifyColumn('is_voluntary'), false)
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('is_archived'))->orWhere($this->qualifyColumn('is_archived'), false));
    }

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
     * Several people paid: what each gave and got back, in the order entered. Empty when one person paid.
     */
    public function payers(): HasMany
    {
        return $this->hasMany(PersonalExpensePayer::class)->orderBy('position');
    }

    public function paidByLabel(): string
    {
        return $this->payers->isEmpty() ? ($this->done_by ?: PersonalExpensePayer::ME) : $this->payers->pluck('name')->unique()->implode(' + ');
    }

    /**
     * What left the user's own money for this expense, by method. A minus is change that came back by
     * another method. Empty when somebody else paid it all.
     *
     * @return array<string, float>
     */
    public function myPartByMethod(): array
    {
        if ($this->payers->isNotEmpty()) {
            return $this->payers->filter->isMe()->groupBy('payment_method')
                ->map(fn (Collection $payers): float => round((float) $payers->sum(fn (PersonalExpensePayer $payer): float => $payer->paid()), 2))
                ->filter(fn (float $amount): bool => abs($amount) > 0.004)
                ->all();
        }
        if (strcasecmp(trim($this->done_by ?: PersonalExpensePayer::ME), PersonalExpensePayer::ME) !== 0) {
            return [];
        }

        $parts = $this->paymentLines->isNotEmpty()
            ? $this->paymentLines->groupBy('payment_method')->map(fn (Collection $lines): float => round((float) $lines->sum('amount'), 2))->all()
            : [$this->payment_method ?: 'Cash' => round($this->totalAmount(), 2)];
        if ($this->changeReceived() > 0 && ! $this->changeCameBackTheSameWay()) {
            $parts[array_key_first($parts)] += $this->changeReceived();
            $parts[$this->changeBackMethod()] = round(($parts[$this->changeBackMethod()] ?? 0) - $this->changeReceived(), 2);
        }

        return $parts;
    }

    public function myPart(): float
    {
        return round(array_sum($this->myPartByMethod()), 2);
    }

    /**
     * What was chosen for the user's part: adjustment, expense (a linked normal expense) or none.
     */
    public function myPartChoice(): string
    {
        return $this->expense_id !== null ? 'expense' : ($this->adjusts_register ? 'adjustment' : 'none');
    }

    /**
     * Personal expenses whose part paid by the user moves the register and wallets without being an expense.
     *
     * @param  Builder<PersonalExpense>  $query
     */
    public function scopeAdjustingRegister(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId)
            ->where('adjusts_register', true)
            ->where(fn (Builder $builder) => $builder->whereNull('is_archived')->orWhere('is_archived', false))
            ->with(['payers', 'paymentLines']);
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
     * a category given to the copy itself is left alone. When several people paid, the copy holds only the
     * user's own part; with no such part there is no copy.
     */
    public function syncLinkedNormalExpense(bool $categoryChanged = false): ?Expense
    {
        $isShared = $this->payers->isNotEmpty();
        if ($isShared && $this->myPart() <= 0) {
            $this->removeLinkedNormalExpense();

            return null;
        }
        if ($this->adjusts_register) {
            $this->update(['adjusts_register' => false]);
        }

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
            'is_approximate' => (bool) $this->is_approximate,
            ...($isShared ? $this->myPartValues() : []),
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

    public function removeLinkedNormalExpense(): void
    {
        if ($this->linkedExpense === null) {
            return;
        }
        $this->linkedExpense->delete();
        $this->update(['expense_id' => null]);
        $this->unsetRelation('linkedExpense');
        $this->moneyBacks()->update(['expense_id' => null]);
    }

    /**
     * The normal copy of a shared bill: only what the user paid.
     *
     * @return array<string, mixed>
     */
    private function myPartValues(): array
    {
        $mine = $this->payers->filter->isMe();
        $methods = $this->myPartByMethod();
        $breakdown = count($methods) > 1
            ? PHP_EOL.'Payment breakdown: '.collect($methods)->map(fn (float $amount, string $method): string => $method.' ₹'.number_format($amount, 2))->implode(', ')
            : '';
        $change = count($methods) === 1 ? (float) $mine->sum('change_back') : 0.0;

        return [
            'amount' => $this->myPart(),
            'gst_amount' => 0,
            'payment_method' => implode(' + ', array_keys($methods)),
            'change_received' => $change > 0 ? $change : null,
            'change_method' => null,
            'notes' => trim(Expense::withoutPaymentBreakdown((string) $this->notes).PHP_EOL.'Total bill: ₹'.number_format($this->totalAmount(), 2).', my part only. Paid with '.$this->payers->reject->isMe()->pluck('name')->unique()->implode(', ').'.'.$breakdown),
        ];
    }

    public function totalAmount(): float
    {
        return (float) $this->amount + (float) ($this->gst_amount ?? 0);
    }
}
