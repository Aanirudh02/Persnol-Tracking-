<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\FriendTransaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceLinkService
{
    public function __construct(
        private readonly FriendTransactionProjector $projector
    ) {}

    /**
     * @param  array<string, mixed>|null  $splitData
     */
    public function syncExpenseFriendLink(Expense $expense, ?array $splitData = null): ?FriendTransaction
    {
        return DB::transaction(function () use ($expense, $splitData): ?FriendTransaction {
            if (! empty($splitData['multi_splits']) && is_array($splitData['multi_splits']) && count($splitData['multi_splits']) > 1) {
                return $this->syncMultiExpenseFriendSplits($expense, $splitData['multi_splits'], $splitData);
            }

            $payload = $this->expenseSplitPayload($expense, $splitData);

            if ($payload === null) {
                $this->removeExpenseFriendLink($expense);

                return null;
            }

            $split = FriendSplit::query()->updateOrCreate(
                [
                    'expense_id' => $expense->id,
                    'friend_id' => $payload['friend_id'],
                ],
                $payload
            );

            // Clean up any stale friend splits for other friends on this expense
            $staleSplits = FriendSplit::query()
                ->where('expense_id', $expense->id)
                ->where('id', '!=', $split->id)
                ->get();
            foreach ($staleSplits as $stale) {
                $this->removeSplit($stale);
            }

            $transaction = $this->projector->syncFriendSplit($split);
            $expense->friend_transaction_id = $transaction->id;
            $expense->saveQuietly();

            return $transaction;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $multiSplits
     * @param  array<string, mixed>  $splitData
     */
    public function syncMultiExpenseFriendSplits(Expense $expense, array $multiSplits, array $splitData = []): ?FriendTransaction
    {
        $activeFriendIds = [];
        $firstTransaction = null;

        foreach ($multiSplits as $item) {
            $friendId = (int) ($item['friend_id'] ?? 0);
            if ($friendId <= 0) {
                continue;
            }

            $activeFriendIds[] = $friendId;
            $hasExplicitShare = isset($item['friend_share']) && $item['friend_share'] !== null && (float) $item['friend_share'] > 0;
            $paidByFriend = round((float) ($item['paid_by_friend_amount'] ?? 0), 2);
            $friendShare = $hasExplicitShare ? round((float) $item['friend_share'], 2) : $paidByFriend;

            if (! $hasExplicitShare) {
                // When friend paid and no share is specified (who paid alone), neither party owes anything
                $diff = 0.0;
                $paidByMeForFriend = 0.0;
                $myShareForFriend = 0.0;
            } else {
                $diff = round($friendShare - $paidByFriend, 2);
                $paidByMeForFriend = $diff > 0 ? $diff : 0.0;
                $myShareForFriend = $diff < 0 ? abs($diff) : 0.0;
            }

            $payload = [
                'user_id' => $expense->user_id,
                'friend_id' => $friendId,
                'expense_id' => $expense->id,
                'description' => $expense->description,
                'date' => $expense->date,
                'payment_method' => $item['payment_method'] ?? $expense->payment_method,
                'total_amount' => round((float) $expense->originalBillTotal(), 2),
                'my_share' => $myShareForFriend,
                'friend_share' => $friendShare,
                'paid_by_me_amount' => $paidByMeForFriend,
                'paid_by_friend_amount' => $paidByFriend,
                'notes' => Arr::get($splitData, 'notes', $expense->notes),
            ];

            $split = FriendSplit::query()->updateOrCreate(
                [
                    'expense_id' => $expense->id,
                    'friend_id' => $friendId,
                ],
                $payload
            );

            $tx = $this->projector->syncFriendSplit($split);
            if ($firstTransaction === null) {
                $firstTransaction = $tx;
            }
        }

        $staleSplits = FriendSplit::query()
            ->where('expense_id', $expense->id)
            ->whereNotIn('friend_id', $activeFriendIds)
            ->get();
        foreach ($staleSplits as $stale) {
            $this->removeSplit($stale);
        }

        if ($firstTransaction) {
            $expense->friend_transaction_id = $firstTransaction->id;
            $expense->saveQuietly();
        }

        return $firstTransaction;
    }

    public function removeExpenseFriendLink(Expense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            $splits = FriendSplit::query()->where('expense_id', $expense->id)->get();
            foreach ($splits as $split) {
                $this->removeSplit($split);
            }

            if ($expense->friend_transaction_id) {
                FriendTransaction::query()->whereKey($expense->friend_transaction_id)->delete();
            }

            $expense->friend_transaction_id = null;
            $expense->saveQuietly();
        });
    }

    /**
     * A split that already has payments is not removed along with an expense change: its payments
     * (and their cash register lines) would disappear without a question.
     */
    private function removeSplit(FriendSplit $split): void
    {
        $paid = (float) $split->payments()->sum('amount');
        if ($split->payments()->exists()) {
            $name = $split->friend?->name ?? 'This friend';
            throw ValidationException::withMessages([
                'splits' => $name.' already has ₹'.number_format($paid, 2).' of payments on this split. Delete those payments on the '.$name.' page first.',
            ]);
        }

        $this->projector->deleteBySource('friend_split', $split->id);
        $split->delete();
        $this->forgetUnusedOneTimePerson($split->friend);
    }

    /**
     * A one-time person exists only for their split, so they go when nothing points at them any more.
     */
    private function forgetUnusedOneTimePerson(?Friend $friend): void
    {
        if ($friend?->is_one_time && ! $friend->hasRecords()) {
            $friend->delete();
        }
    }

    public function syncCreditDebtToFriend(CreditDebt $item): ?FriendTransaction
    {
        return DB::transaction(fn (): ?FriendTransaction => $this->projector->syncCreditDebt($item));
    }

    public function removeCreditDebtLink(CreditDebt $item): void
    {
        DB::transaction(function () use ($item): void {
            $this->projector->deleteBySource('credit_debt', $item->id);
            $item->friend_transaction_id = null;
            $item->saveQuietly();
        });
    }

    /**
     * @param  array<string, mixed>|null  $splitData
     * @return array<string, mixed>|null
     */
    public function expenseSplitPayload(Expense $expense, ?array $splitData = null): ?array
    {
        $friendId = (int) ($splitData['friend_id'] ?? $expense->split_with_friend_id ?? $expense->paid_by_friend_id ?? 0);
        if ($friendId <= 0) {
            return null;
        }

        $hasShares = ($splitData && ($splitData['my_share'] !== null || $splitData['friend_share'] !== null))
            || ($expense->split_my_share !== null || $expense->split_friend_share !== null);

        $total = round((float) $expense->originalBillTotal(), 2);
        $paidByMode = (string) ($splitData['paid_by_mode'] ?? $this->legacyPaidByMode($expense));
        $paidByMe = round((float) ($splitData['paid_by_me_amount'] ?? $this->defaultPaidByMeAmount($paidByMode, $total)), 2);
        $paidByFriend = round((float) ($splitData['paid_by_friend_amount'] ?? $this->defaultPaidByFriendAmount($paidByMode, $total)), 2);

        if (! $hasShares) {
            $myShare = $paidByMe;
            $friendShare = $paidByFriend;
            $paidByMeForSplit = $paidByMe;
        } else {
            $myShare = round((float) ($splitData['my_share'] ?? $expense->split_my_share ?? $total), 2);
            $friendShare = round((float) ($splitData['friend_share'] ?? $expense->split_friend_share ?? max(0, $total - $myShare)), 2);
            $paidByMeForSplit = $paidByMe;
        }

        return [
            'user_id' => $expense->user_id,
            'friend_id' => $friendId,
            'description' => $expense->description,
            'date' => $expense->date,
            'payment_method' => $splitData['payment_method'] ?? $expense->payment_method,
            'total_amount' => $total,
            'my_share' => $myShare,
            'friend_share' => $friendShare,
            'paid_by_me_amount' => $paidByMeForSplit,
            'paid_by_friend_amount' => $paidByFriend,
            'notes' => Arr::get($splitData, 'notes', $expense->notes),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createStandaloneSplit(Friend $friend, array $data): FriendSplit
    {
        return DB::transaction(function () use ($friend, $data): FriendSplit {
            $split = FriendSplit::query()->create([
                'user_id' => $friend->user_id,
                'friend_id' => $friend->id,
                'description' => $data['description'],
                'date' => $data['date'],
                'payment_method' => $data['payment_method'] ?? null,
                'total_amount' => $data['total_amount'],
                'my_share' => $data['my_share'],
                'friend_share' => $data['friend_share'],
                'paid_by_me_amount' => $data['paid_by_me_amount'],
                'paid_by_friend_amount' => $data['paid_by_friend_amount'],
                'notes' => $data['notes'] ?? null,
            ]);

            $this->projector->syncFriendSplit($split);

            return $split;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStandaloneSplit(FriendSplit $split, array $data): FriendSplit
    {
        return DB::transaction(function () use ($split, $data): FriendSplit {
            $split->update([
                'friend_id' => $data['friend_id'],
                'description' => $data['description'],
                'date' => $data['date'],
                'payment_method' => $data['payment_method'] ?? null,
                'total_amount' => $data['total_amount'],
                'my_share' => $data['my_share'],
                'friend_share' => $data['friend_share'],
                'paid_by_me_amount' => $data['paid_by_me_amount'],
                'paid_by_friend_amount' => $data['paid_by_friend_amount'],
                'notes' => $data['notes'] ?? null,
            ]);

            $this->projector->syncFriendSplit($split->fresh());

            return $split->fresh();
        });
    }

    public function deleteStandaloneSplit(FriendSplit $split): void
    {
        DB::transaction(function () use ($split): void {
            $this->projector->deleteBySource('friend_split', $split->id);
            $split->delete();
        });
    }

    private function legacyPaidByMode(Expense $expense): string
    {
        return match ($expense->paid_by_type) {
            'friend' => 'friend',
            'split' => 'split',
            default => 'me',
        };
    }

    private function defaultPaidByMeAmount(string $paidByMode, float $total): float
    {
        return match ($paidByMode) {
            'friend' => 0,
            'split' => 0,
            default => $total,
        };
    }

    private function defaultPaidByFriendAmount(string $paidByMode, float $total): float
    {
        return match ($paidByMode) {
            'friend' => $total,
            'split' => $total,
            default => 0,
        };
    }
}
