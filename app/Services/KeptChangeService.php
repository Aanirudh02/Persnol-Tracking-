<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\FamilyMember;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The change of a bill kept by somebody other than the one who gave the money. The expense itself always counts
 * the change as back with the giver; this saves where it went, once, when the expense is added. From then on it
 * is an entry of its own (a money move, a credit or an income) and does not follow the expense.
 */
class KeptChangeService
{
    public function __construct(private FamilyMoveService $moves) {}

    /**
     * Who kept the change of a personal expense, or null when the giver did. Checked before anything is saved.
     */
    public function keeperFrom(Request $request): ?string
    {
        $name = $request->input('change_kept_by');
        if (blank($name)) {
            return null;
        }
        if (is_string($name) && $this->isMe($name)) {
            return PersonalExpensePayer::ME;
        }

        return (is_string($name) ? $this->member($request->user()->id, $name)?->name : null)
            ?? throw ValidationException::withMessages(['change_kept_by' => 'Pick a family member.']);
    }

    /**
     * @return string|null a sentence for the message shown after saving
     */
    public function fromPersonal(PersonalExpense $expense, ?string $keeper, bool $isIncome): ?string
    {
        if ($keeper === null) {
            return null;
        }
        $parts = $expense->payers->isNotEmpty()
            ? $expense->payers->toBase()->map(fn (PersonalExpensePayer $payer): array => [$payer->name, (float) $payer->change_back, $payer->payment_method])
            : collect([[$expense->done_by ?: PersonalExpensePayer::ME, $expense->changeReceived(), $expense->changeBackMethod()]]);
        $parts = $parts->filter(fn (array $part): bool => $part[1] > 0 && strcasecmp(trim($part[0]), $keeper) !== 0);
        if ($parts->isEmpty()) {
            return null;
        }

        $isMyIncome = $isIncome && $this->isMe($keeper);
        DB::transaction(function () use ($parts, $expense, $keeper, $isMyIncome): void {
            foreach ($parts as [$giver, $change, $method]) {
                $this->moves->save($expense->user_id, [
                    'date' => $expense->date->toDateString(),
                    'from_member_id' => $this->memberId($expense->user_id, $giver),
                    'to_member_id' => $this->memberId($expense->user_id, $keeper),
                    'is_from_outside' => false,
                    'amount' => $change,
                    'payment_method' => $method,
                    'notes' => 'Change of '.($expense->description ?: 'a personal expense'),
                ], $isMyIncome, null);
            }
        });

        return 'The change of ₹'.number_format((float) $parts->sum(1), 2).' kept by '.$keeper.' is in Family money'.($isMyIncome ? ' and in your Income' : '').'.';
    }

    /**
     * Change of a friend's money that I kept: a credit I owe back, or my income.
     *
     * @param  array<int|string, mixed>  $splits  as the form sends them, after ExpenseFormInput::takeOffFriendChange()
     */
    public function fromFriends(Expense $expense, array $splits): void
    {
        $friends = $expense->friendSplits()->with('friend')->get()->pluck('friend', 'friend_id');
        foreach ($splits as $split) {
            $friend = is_array($split) ? $friends->get((int) ($split['friend_id'] ?? 0)) : null;
            if ($friend === null) {
                continue;
            }
            $change = round((float) ($split['change_back'] ?? 0), 2);
            $kept = $split['change_kept'] ?? null;
            if ($change <= 0 || ! in_array($kept, ['owe', 'income'], true)) {
                continue;
            }
            $shared = [
                'user_id' => $expense->user_id,
                'amount' => $change,
                'date' => $expense->date->toDateString(),
                'payment_method' => ($split['payment_method'] ?? null) ?: 'Cash',
                'description' => 'Change of '.$expense->description,
            ];
            if ($kept === 'owe') {
                CreditDebt::create([...$shared, 'friend_id' => $friend->id, 'type' => 'credit', 'amount_paid' => 0, 'source' => 'manual', 'status' => 'yet_to_pay']);
            } else {
                Income::create([
                    ...$shared,
                    'source' => mb_substr($friend->name, 0, 100),
                    'time' => $expense->time ?: now()->format('H:i'),
                    'tally_mode' => 'separate',
                    'daily_record_id' => DailyRecord::forUserOnDate($expense->user_id, $expense->date)->id,
                ]);
            }
        }
    }

    private function isMe(string $name): bool
    {
        return strcasecmp(trim($name), PersonalExpensePayer::ME) === 0;
    }

    private function member(int $userId, string $name): ?FamilyMember
    {
        return FamilyMember::query()->where('user_id', $userId)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    /**
     * Null is the user. A giver typed with "Other" becomes a family member, or the move would have nobody.
     */
    private function memberId(int $userId, string $name): ?int
    {
        return $this->isMe($name) ? null : ($this->member($userId, $name) ?? FamilyMember::create(['user_id' => $userId, 'name' => trim($name)]))->id;
    }
}
