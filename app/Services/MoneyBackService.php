<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Income;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records money that comes back (Phase 2.5b): given back on an income, refund or paid back
 * on a normal or personal expense. None of these is an expense or an income: they lower the
 * income's or the expense's net amount, and move the Daily Cash Register on their own date.
 */
class MoneyBackService
{
    /**
     * How many normal and personal expenses are still waiting to be paid back.
     */
    public static function waitingCountFor(int $userId): int
    {
        $stillDue = fn (Expense|PersonalExpense $record): bool => $record->payBackStillDue() > 0;

        return Expense::query()->where('user_id', $userId)->expectingPayBack()->with('moneyBacks')->get()->filter($stillDue)->count()
            + PersonalExpense::query()->where('user_id', $userId)->expectingPayBack()->with('moneyBacks')->get()->filter($stillDue)->count();
    }

    /**
     * Kinds each kind of record can take.
     *
     * @return array<int, string>
     */
    public function kindsFor(Income|Expense|PersonalExpense $record): array
    {
        return $record instanceof Income
            ? [MoneyBack::KIND_GIVEN_BACK]
            : [MoneyBack::KIND_REFUND, MoneyBack::KIND_PAID_BACK];
    }

    /**
     * The most that can still come back on this record.
     */
    public function maxAmountFor(Income|Expense|PersonalExpense $record): float
    {
        return $record->netAmount();
    }

    /**
     * @param  array{kind: string, amount: float|string, payment_method: string, date: string, time?: string|null, person?: string|null, note?: string|null}  $data
     */
    public function record(Income|Expense|PersonalExpense $record, array $data): MoneyBack
    {
        if (! in_array($data['kind'], $this->kindsFor($record), true)) {
            throw ValidationException::withMessages(['kind' => 'This kind of money back does not fit here.']);
        }

        $amount = round((float) $data['amount'], 2);
        $max = $this->maxAmountFor($record);
        if ($amount <= 0 || $amount > $max + 0.005) {
            throw ValidationException::withMessages([
                'amount' => 'Money back can be at most ₹'.number_format($max, 2).' here.',
            ]);
        }

        if ($data['kind'] === MoneyBack::KIND_PAID_BACK && blank($data['person'] ?? null)) {
            $data['person'] = $record->pay_back_expected_from ?? null;
        }

        return DB::transaction(function () use ($record, $data, $amount): MoneyBack {
            $moneyBack = MoneyBack::create([
                'user_id' => $record->user_id,
                'kind' => $data['kind'],
                'income_id' => $record instanceof Income ? $record->id : null,
                'expense_id' => match (true) {
                    $record instanceof Expense => $record->id,
                    $record instanceof PersonalExpense => $record->expense_id,
                    default => null,
                },
                'personal_expense_id' => $record instanceof PersonalExpense ? $record->id : null,
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'date' => $data['date'],
                'time' => filled($data['time'] ?? null) ? substr((string) $data['time'], 0, 5) : now()->format('H:i'),
                'person' => filled($data['person'] ?? null) ? trim((string) $data['person']) : null,
                'note' => $data['note'] ?? null,
            ]);

            AuditService::log('money_back', $moneyBack->id, 'created', null, $moneyBack->toArray(), $moneyBack->kindLabel().' recorded');

            return $moneyBack;
        });
    }

    public function remove(MoneyBack $moneyBack): void
    {
        DB::transaction(function () use ($moneyBack): void {
            AuditService::log('money_back', $moneyBack->id, 'deleted', $moneyBack->toArray(), null, $moneyBack->kindLabel().' removed');
            $moneyBack->delete();
        });
    }

    /**
     * An edit may not lower an amount below what already came back (or was given back).
     */
    public function assertAmountCoversMoneyBack(Income|Expense|PersonalExpense $record, float $newTotal): void
    {
        $alreadyBack = $record instanceof Income ? $record->givenBackTotal() : $record->moneyBackTotal();

        if ($newTotal + 0.005 < $alreadyBack) {
            throw ValidationException::withMessages([
                'amount' => '₹'.number_format($alreadyBack, 2).' already came back on this entry, so the amount cannot be lower than that. Remove the money back first.',
            ]);
        }
    }

    /**
     * Mark (or clear, with an empty person) "To be paid back by …" on an expense.
     */
    public function expectPayBack(Expense|PersonalExpense $record, ?string $person, ?float $amount): void
    {
        $person = filled($person) ? trim($person) : null;
        $amount = $person !== null && $amount !== null && $amount > 0 ? round($amount, 2) : null;

        if ($amount !== null && $amount > $record->totalAmount() + 0.005) {
            throw ValidationException::withMessages([
                'pay_back_expected_amount' => 'It can be at most the expense amount (₹'.number_format($record->totalAmount(), 2).').',
            ]);
        }

        $old = $record->only(['pay_back_expected_from', 'pay_back_expected_amount']);
        $record->update(['pay_back_expected_from' => $person, 'pay_back_expected_amount' => $amount]);

        AuditService::log(
            $record instanceof PersonalExpense ? 'personal_expense' : 'expense',
            $record->id,
            'updated',
            $old,
            $record->only(['pay_back_expected_from', 'pay_back_expected_amount']),
            $person ? 'To be paid back by '.$person : 'No longer waiting to be paid back'
        );
    }
}
