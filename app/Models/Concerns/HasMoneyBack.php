<?php

namespace App\Models\Concerns;

use App\Models\MoneyBack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Money that comes back on an expense (normal or personal), Phase 2.5b.
 *
 * - `amount` (+ GST) is always the real cost. Change handed back on a payment is kept in
 *   `change_received`, so "you gave" = cost + change on that payment.
 * - Refunds and "paid back" rows (money_backs) lower the net cost of the expense.
 * - "To be paid back by …" keeps it on the Waiting list until enough is paid back.
 */
trait HasMoneyBack
{
    abstract protected function moneyBackForeignKey(): string;

    public function moneyBacks(): HasMany
    {
        return $this->hasMany(MoneyBack::class, $this->moneyBackForeignKey())->orderBy('date')->orderBy('id');
    }

    public function changeReceived(): float
    {
        return round((float) ($this->change_received ?? 0), 2);
    }

    /**
     * The method the change came back by; empty means the way it was paid.
     */
    public function changeBackMethod(): string
    {
        return $this->change_method ?: (trim((string) $this->payment_method) ?: 'Cash');
    }

    /**
     * Whether the change came back the same way it was paid (cash paid, cash change), in
     * which case it only lowers what left that method. Otherwise it is money in by another method.
     */
    public function changeCameBackTheSameWay(): bool
    {
        $paidMethods = array_map('trim', explode('+', (string) ($this->payment_method ?: 'Cash')));

        return in_array($this->changeBackMethod(), $paidMethods, true);
    }

    /**
     * Refunds and paid back on this expense.
     */
    public function moneyBackTotal(): float
    {
        $rows = $this->relationLoaded('moneyBacks') ? $this->moneyBacks : $this->moneyBacks()->get();

        return round((float) $rows->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)->sum('amount'), 2);
    }

    public function paidBackTotal(): float
    {
        $rows = $this->relationLoaded('moneyBacks') ? $this->moneyBacks : $this->moneyBacks()->get();

        return round((float) $rows->where('kind', MoneyBack::KIND_PAID_BACK)->sum('amount'), 2);
    }

    /**
     * The real cost after refunds and money paid back.
     */
    public function netAmount(): float
    {
        return round(max(0, $this->totalAmount() - $this->moneyBackTotal()), 2);
    }

    /**
     * netAmount() in SQL. Use it after joinMoneyBack().
     */
    public static function netSql(): string
    {
        $table = (new static)->getTable();
        $cost = "({$table}.amount + COALESCE({$table}.gst_amount, 0))";

        return "(CASE WHEN money_back_totals.back IS NULL THEN {$cost} WHEN money_back_totals.back > {$cost} THEN 0 ELSE {$cost} - money_back_totals.back END)";
    }

    /**
     * Puts each record's refunds and money paid back next to it, for netSql().
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeJoinMoneyBack(Builder $query): Builder
    {
        $key = $this->moneyBackForeignKey();
        $backs = MoneyBack::query()
            ->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)
            ->whereNotNull($key)
            ->selectRaw("{$key}, SUM(amount) as back")
            ->groupBy($key);

        return $query->leftJoinSub($backs, 'money_back_totals', "money_back_totals.{$key}", '=', $this->getQualifiedKeyName());
    }

    /**
     * What the matching records cost after their refunds and money paid back.
     *
     * @param  Builder<static>  $query
     */
    public function scopeNetSum(Builder $query): float
    {
        return round((float) (clone $query)->joinMoneyBack()->sum(DB::raw(static::netSql())), 2);
    }

    /**
     * netSum(), and how much came back and is taken off in it.
     *
     * @param  Builder<static>  $query
     * @return array{amount: float, back: float}
     */
    public function scopeNetAndBack(Builder $query): array
    {
        $table = $this->getTable();
        $net = static::netSql();
        $row = (clone $query)->joinMoneyBack()->reorder()->toBase()
            ->selectRaw("SUM({$net}) as amount, SUM({$table}.amount + COALESCE({$table}.gst_amount, 0) - {$net}) as back")
            ->first();

        return ['amount' => round((float) $row?->amount, 2), 'back' => round((float) $row?->back, 2)];
    }

    public function isExpectingPayBack(): bool
    {
        return filled($this->pay_back_expected_from);
    }

    public function payBackExpectedAmount(): float
    {
        $expected = (float) ($this->pay_back_expected_amount ?? 0);

        return round($expected > 0 ? $expected : $this->totalAmount(), 2);
    }

    /**
     * What is still to be paid back; 0 when nothing is expected or it is all paid back.
     */
    public function payBackStillDue(): float
    {
        if (! $this->isExpectingPayBack()) {
            return 0.0;
        }

        return round(max(0, $this->payBackExpectedAmount() - $this->paidBackTotal()), 2);
    }

    /**
     * Expenses marked "To be paid back by …".
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeExpectingPayBack(Builder $query): Builder
    {
        return $query->whereNotNull('pay_back_expected_from')->where('pay_back_expected_from', '!=', '');
    }
}
