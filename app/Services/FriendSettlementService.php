<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\EntryPayment;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\Settlement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pays several entries of one person in one go, and moves an old per-person settlement onto an entry.
 */
class FriendSettlementService
{
    public function __construct(
        private readonly CreditDebtPaymentService $creditDebtPayments,
        private readonly FinanceLinkService $linkService,
    ) {}

    /**
     * @param  array<string, float>  $amounts  entry key ("split-5", "credit-2", "debt-9") => amount
     * @param  array{paid_on: string, payment_method: string, notes: ?string}  $payment
     */
    public function payEntries(Friend $friend, array $amounts, array $payment, bool $filePayments, bool $inRegister): int
    {
        DB::transaction(function () use ($friend, $amounts, $payment, $filePayments, $inRegister): void {
            foreach ($amounts as $key => $amount) {
                $entry = $this->findEntry($friend, (string) $key);
                if (! $entry || $entry->remaining() <= 0) {
                    throw ValidationException::withMessages(['amounts' => 'One of these entries is already settled. Open the page again.']);
                }

                if ($entry instanceof FriendSplit) {
                    $this->paySplit($entry, $amount, $payment, $inRegister);

                    continue;
                }

                $owedPart = round(min($amount, $entry->remaining()), 2);
                if ($filePayments && ($error = $this->creditDebtPayments->filingError($entry, $owedPart))) {
                    throw ValidationException::withMessages(['amounts' => ($entry->description ?: ucfirst($entry->type)).': '.$error]);
                }

                $this->creditDebtPayments->add($entry, [...$payment, 'amount' => $amount], $filePayments);
                $this->linkService->syncCreditDebtToFriend($entry->fresh());
            }
        });

        return count($amounts);
    }

    public function assignToEntry(Friend $friend, Settlement $settlement, string $key): void
    {
        $entry = $this->findEntry($friend, $key);
        $sign = match (true) {
            ! $entry => 0,
            $entry instanceof FriendSplit => $entry->owedSign(),
            default => $entry->type === 'debt' ? 1 : -1,
        };
        $neededSign = $settlement->direction === EntryPayment::FRIEND_PAID ? 1 : -1;

        if ($sign !== $neededSign || $entry->remaining() <= 0) {
            throw ValidationException::withMessages(['entry' => 'Choose an open entry that this money was paid for.']);
        }

        $payment = [
            'amount' => (float) $settlement->amount,
            'paid_on' => $settlement->date->toDateString(),
            'payment_method' => $settlement->payment_method,
            'notes' => $settlement->notes ?: 'Earlier settlement',
        ];

        DB::transaction(function () use ($entry, $settlement, $payment): void {
            if ($entry instanceof FriendSplit) {
                $this->paySplit($entry, $payment['amount'], $payment, false);
            } else {
                $this->creditDebtPayments->add($entry, $payment);
                $this->linkService->syncCreditDebtToFriend($entry->fresh());
            }

            AuditService::log(
                module: 'settlement',
                recordId: $settlement->id,
                action: 'assigned',
                oldValues: $settlement->toArray(),
                reason: 'Turned into a payment of one entry'
            );
            $settlement->delete();
        });
    }

    private function findEntry(Friend $friend, string $key): CreditDebt|FriendSplit|null
    {
        if (! preg_match('/^(split|credit|debt)-(\d+)$/', $key, $parts)) {
            return null;
        }

        return $parts[1] === 'split'
            ? FriendSplit::query()->with('payments')->where('friend_id', $friend->id)->find((int) $parts[2])
            : CreditDebt::query()->where('friend_id', $friend->id)->where('type', $parts[1])->find((int) $parts[2]);
    }

    /**
     * @param  array{paid_on: string, payment_method: ?string, notes: ?string}  $payment
     */
    private function paySplit(FriendSplit $split, float $amount, array $payment, bool $inRegister): void
    {
        $split->payments()->create([
            'user_id' => $split->user_id,
            'direction' => $split->owedSign() > 0 ? EntryPayment::FRIEND_PAID : EntryPayment::I_PAID,
            'amount' => $amount,
            'paid_on' => $payment['paid_on'],
            'payment_method' => $payment['payment_method'],
            'notes' => $payment['notes'],
            'in_register' => $inRegister,
        ]);
    }
}
