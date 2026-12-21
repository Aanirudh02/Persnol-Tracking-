<?php

namespace App\Services;

use App\Models\EntryPayment;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MoneyBack;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function __construct(
        private readonly OptionsService $options
    ) {}

    public function enabledWallets(int $userId): Collection
    {
        return PaymentWallet::query()
            ->where('user_id', $userId)
            ->where('is_enabled', true)
            ->orderBy('payment_method')
            ->get()
            ->map(function (PaymentWallet $wallet) use ($userId) {
                $wallet->current_balance = $this->balanceFor($userId, $wallet);

                return $wallet;
            });
    }

    public function displayWallets(int $userId): Collection
    {
        $order = $this->options->names('payment_method', $userId);

        return $this->walletsWithPlaceholders($userId)
            ->sortBy(function (PaymentWallet $wallet) use ($order): int {
                $index = array_search($wallet->payment_method, $order, true);

                return $index === false ? 999 : $index;
            })
            ->values()
            ->map(function (PaymentWallet $wallet) use ($userId): PaymentWallet {
                $wallet->current_balance = $this->balanceFor($userId, $wallet);

                return $wallet;
            });
    }

    public function balanceFor(int $userId, PaymentWallet $wallet): float
    {
        $asOf = $wallet->opening_as_of?->toDateString() ?? '1970-01-01';
        $method = $wallet->payment_method;

        $income = (float) Income::query()
            ->where('incomes.user_id', $userId)
            ->where('incomes.payment_method', $method)
            ->where('incomes.date', '>=', $asOf)
            ->leftJoin('income_categories', 'incomes.category_id', '=', 'income_categories.id')
            ->where(function ($query) {
                $query->whereNull('income_categories.is_archived')
                    ->orWhere('income_categories.is_archived', false);
            })
            ->sum('incomes.amount');

        $expense = (float) Expense::query()
            ->where('expenses.user_id', $userId)
            ->where('expenses.payment_method', $method)
            ->where('expenses.date', '>=', $asOf)
            ->where('expenses.is_voluntary', false)
            ->where('expenses.is_archived', false)
            ->whereNull('expenses.parent_id')
            ->leftJoin('expense_categories', 'expenses.category_id', '=', 'expense_categories.id')
            ->leftJoin('friend_splits', 'friend_splits.expense_id', '=', 'expenses.id')
            ->where(function ($query) {
                $query->whereNull('expense_categories.is_archived')
                    ->orWhere('expense_categories.is_archived', false);
            })
            ->sum(DB::raw('CASE WHEN friend_splits.id IS NULL THEN expenses.amount + expenses.gst_amount ELSE friend_splits.paid_by_me_amount END'));

        $multiExpenses = Expense::query()
            ->where('expenses.user_id', $userId)
            ->where('expenses.date', '>=', $asOf)
            ->where('expenses.is_voluntary', false)
            ->where('expenses.is_archived', false)
            ->whereNull('expenses.parent_id')
            ->where('expenses.payment_method', '!=', $method)
            ->where(function ($q) {
                $q->where('expenses.payment_method', 'like', '%+%')
                    ->orWhere('expenses.notes', 'like', '%Payment breakdown%');
            })
            ->leftJoin('expense_categories', 'expenses.category_id', '=', 'expense_categories.id')
            ->where(function ($query) {
                $query->whereNull('expense_categories.is_archived')
                    ->orWhere('expense_categories.is_archived', false);
            })
            ->get();

        foreach ($multiExpenses as $mExp) {
            $bd = $mExp->paymentBreakdownAmounts();
            if (isset($bd[$method])) {
                $expense += (float) $bd[$method];
            }
        }

        [$moneyIn, $moneyOut] = $this->moneyBackFlows($userId, $method, $asOf);

        return round((float) $wallet->opening_balance + $income - $expense + $moneyIn - $moneyOut, 2);
    }

    /**
     * Money back for one method since a date, as the cash register counts it (Phase 2.5b):
     * refund and paid back in, given back out, and change that came back by another method
     * (in on the change method, the extra given out on the paid method), plus the split payments
     * the user added to the register, and their part of personal expenses saved as an adjustment.
     *
     * @return array{0: float, 1: float}
     */
    private function moneyBackFlows(int $userId, string $method, string $asOf): array
    {
        $moneyBacks = MoneyBack::query()
            ->where('user_id', $userId)
            ->where('payment_method', $method)
            ->where('date', '>=', $asOf)
            ->where(fn ($query) => $query->whereHas('income', fn ($income) => $income->inLiveCategory())->orWhereHas('expense'));

        $in = (float) (clone $moneyBacks)->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)->sum('amount');
        $out = (float) (clone $moneyBacks)->where('kind', MoneyBack::KIND_GIVEN_BACK)->sum('amount');

        Expense::query()
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->where('is_archived', false)
            ->where('date', '>=', $asOf)
            ->where('change_received', '>', 0)
            ->whereNotNull('change_method')
            ->get()
            ->reject(fn (Expense $expense): bool => $expense->changeCameBackTheSameWay())
            ->each(function (Expense $expense) use ($method, &$in, &$out): void {
                if ($expense->changeBackMethod() === $method) {
                    $in += $expense->changeReceived();
                }
                if (array_key_first($expense->paymentBreakdownAmounts()) === $method) {
                    $out += $expense->changeReceived();
                }
            });

        EntryPayment::query()
            ->where('user_id', $userId)
            ->where('in_register', true)
            ->where('payment_method', $method)
            ->where('paid_on', '>=', $asOf)
            ->get()
            ->each(function (EntryPayment $payment) use (&$in, &$out): void {
                $payment->isMoneyIn() ? $in += abs((float) $payment->amount) : $out += abs((float) $payment->amount);
            });

        PersonalExpense::query()
            ->adjustingRegister($userId)
            ->where('date', '>=', $asOf)
            ->get()
            ->each(function (PersonalExpense $expense) use ($method, &$in, &$out): void {
                $part = $expense->myPartByMethod()[$method] ?? 0.0;
                $part < 0 ? $in += abs($part) : $out += $part;
            });

        return [round($in, 2), round($out, 2)];
    }

    public function currentBalanceTotal(int $userId): float
    {
        return round((float) $this->enabledWallets($userId)->sum('current_balance'), 2);
    }

    /**
     * Saved wallets plus unsaved, disabled placeholders for payment methods that have
     * no wallet yet — so pages can list every method without writing rows on view.
     *
     * @return Collection<int, PaymentWallet>
     */
    public function walletsWithPlaceholders(int $userId): Collection
    {
        $saved = PaymentWallet::query()->where('user_id', $userId)->get();

        $placeholders = collect($this->options->names('payment_method', $userId))
            ->reject(fn (string $method) => $saved->contains('payment_method', $method))
            ->map(fn (string $method) => new PaymentWallet([
                'user_id' => $userId,
                'payment_method' => $method,
                'is_enabled' => false,
                'opening_balance' => 0,
                'opening_as_of' => now()->toDateString(),
            ]));

        return $saved->toBase()->concat($placeholders)->values();
    }

    public function ensureDefaults(int $userId): void
    {
        foreach ($this->options->names('payment_method', $userId) as $method) {
            PaymentWallet::firstOrCreate(
                ['user_id' => $userId, 'payment_method' => $method],
                [
                    'is_enabled' => false,
                    'opening_balance' => 0,
                    'opening_as_of' => now()->toDateString(),
                ]
            );
        }
    }
}
