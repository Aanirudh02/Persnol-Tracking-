<?php

namespace App\Models\Concerns;

use App\Models\MoneyBack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Adds up in SQL what netAmount() gives for one record: the full amount less the money back that lowers it.
 * Expenses are lowered by refunds and money paid back, income by what was given back out of it.
 */
trait SumsNetOfMoneyBack
{
    abstract protected function moneyBackForeignKey(): string;

    /**
     * The money_backs rows that lower this kind of record.
     *
     * @param  Builder<MoneyBack>  $backs
     * @return Builder<MoneyBack>
     */
    abstract protected function loweringMoneyBacks(Builder $backs): Builder;

    /**
     * The amount before anything came back.
     */
    protected static function fullSql(): string
    {
        $table = (new static)->getTable();

        return "({$table}.amount + COALESCE({$table}.gst_amount, 0))";
    }

    /**
     * netAmount() in SQL. Use it after joinMoneyBack().
     */
    public static function netSql(): string
    {
        $full = static::fullSql();

        return "(CASE WHEN money_back_totals.back IS NULL THEN {$full} WHEN money_back_totals.back > {$full} THEN 0 ELSE {$full} - money_back_totals.back END)";
    }

    /**
     * Puts each record's money back next to it, for netSql().
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeJoinMoneyBack(Builder $query): Builder
    {
        $key = $this->moneyBackForeignKey();
        $backs = $this->loweringMoneyBacks(MoneyBack::query())
            ->whereNotNull($key)
            ->selectRaw("{$key}, SUM(amount) as back")
            ->groupBy($key);

        return $query->leftJoinSub($backs, 'money_back_totals', "money_back_totals.{$key}", '=', $this->getQualifiedKeyName());
    }

    /**
     * What the matching records come to after money back.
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
        $full = static::fullSql();
        $net = static::netSql();
        $row = (clone $query)->joinMoneyBack()->reorder()->toBase()
            ->selectRaw("SUM({$net}) as amount, SUM({$full} - {$net}) as back")
            ->first();

        return ['amount' => round((float) $row?->amount, 2), 'back' => round((float) $row?->back, 2)];
    }
}
