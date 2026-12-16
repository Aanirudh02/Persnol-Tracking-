<?php

namespace App\Services;

use App\Models\CreditDebt;
use App\Models\Friend;
use App\Models\FriendSplit;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Splits, credits and debts as one kind of row, so every list of them looks and works the same.
 *
 * @phpstan-type LedgerRow array{key: string, kind: string, model: CreditDebt|FriendSplit, friend: ?Friend, date: \Illuminate\Support\Carbon, description: string, sign: int, amount: float, paid: float, left: float, extra: float, status: string}
 */
class LedgerService
{
    public const STATUSES = [
        'open' => 'Open',
        'part' => 'Part paid',
        'settled' => 'Settled',
        'extra' => 'Extra paid',
    ];

    /** What an opened credit or debt line shows. */
    private const CREDIT_RELATIONS = [
        'friend', 'payments.expense', 'payments.personalExpense', 'payments.income', 'linkedExpense',
        'linkedPersonalExpense', 'linkedExpenses', 'linkedPersonalExpenses', 'linkedIncomes',
    ];

    /**
     * @return LedgerRow
     */
    public function row(CreditDebt|FriendSplit $entry): array
    {
        $isSplit = $entry instanceof FriendSplit;
        $left = round($entry->remaining(), 2);
        $extra = $entry->extraPaid();
        $paid = $isSplit ? $entry->paidAmount() : round((float) $entry->amount_paid, 2);
        $forgiven = $isSplit ? 0.0 : (float) $entry->settled_discount_amount;

        return [
            'key' => ($isSplit ? 'split' : $entry->type).'-'.$entry->id,
            'kind' => $isSplit ? 'split' : $entry->type,
            'model' => $entry,
            'friend' => $entry->friend,
            'date' => $entry->date,
            'description' => $entry->description ?: 'No description',
            // 1: the friend owes me, -1: I owe the friend
            'sign' => $isSplit ? $entry->owedSign() : ($entry->type === 'debt' ? 1 : -1),
            'amount' => $isSplit ? abs($entry->netAmount()) : (float) $entry->amount,
            'paid' => $paid,
            'left' => $left,
            'extra' => $extra,
            'status' => match (true) {
                $extra > 0 => 'extra',
                $left <= 0 => 'settled',
                $paid > 0 || $forgiven > 0 => 'part',
                default => 'open',
            },
        ];
    }

    /**
     * Every split, credit and debt of one person, newest first.
     *
     * @return Collection<int, LedgerRow>
     */
    public function forFriend(Friend $friend): Collection
    {
        $friend->loadMissing([
            'friendSplits.payments',
            ...array_map(fn (string $relation): string => 'creditDebts.'.$relation, array_diff(self::CREDIT_RELATIONS, ['friend'])),
        ]);

        return $friend->friendSplits->toBase()
            ->merge($friend->creditDebts->toBase())
            ->each(fn (CreditDebt|FriendSplit $entry) => $entry->setRelation('friend', $friend))
            ->map(fn (CreditDebt|FriendSplit $entry): array => $this->row($entry))
            ->sortBy([
                fn (array $a, array $b): int => $b['date'] <=> $a['date'],
                fn (array $a, array $b): int => $b['model']->created_at <=> $a['model']->created_at,
            ])
            ->values();
    }

    /**
     * One page of the Splits, Credits or Debts list, with its counts and open total.
     *
     * @return array{rows: LengthAwarePaginator, counts: array<string, int>, openTotals: array{owed_to_me: float, i_owe: float}}
     */
    public function page(Request $request, string $kind, int $perPage = 20): array
    {
        $userId = $request->user()->id;
        $query = $kind === 'split'
            ? FriendSplit::query()->with(['friend', 'payments'])
            : CreditDebt::query()->where('type', $kind)->with('friend');

        $all = $query->where('user_id', $userId)
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->get()
            ->toBase()
            ->map(fn (CreditDebt|FriendSplit $entry): array => $this->row($entry));

        $matching = $this->filter($all, '', (string) $request->query('q', ''));
        $filtered = $this->filter($matching, (string) $request->query('status', ''), '');

        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $filtered->forPage($page, $perPage)->values();
        if ($kind !== 'split') {
            CreditDebt::query()->getModel()->newCollection($items->pluck('model')->all())->load(self::CREDIT_RELATIONS);
        }

        return [
            'rows' => new LengthAwarePaginator($items, $filtered->count(), $perPage, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]),
            'counts' => $this->statusCounts($matching),
            'openTotals' => $this->openTotals($all),
        ];
    }

    /**
     * @param  Collection<int, LedgerRow>  $rows
     * @return Collection<int, LedgerRow>
     */
    public function filter(Collection $rows, string $status, string $search): Collection
    {
        $search = mb_strtolower(trim($search));

        return $rows
            ->when(array_key_exists($status, self::STATUSES), fn (Collection $rows) => $rows->where('status', $status))
            ->when($search !== '', fn (Collection $rows) => $rows->filter(
                fn (array $row): bool => str_contains(mb_strtolower($row['description'].' '.$row['friend']?->name), $search)
            ))
            ->values();
    }

    /**
     * @param  Collection<int, LedgerRow>  $rows
     * @return array<string, int>
     */
    public function statusCounts(Collection $rows): array
    {
        $counts = ['' => $rows->count()];
        foreach (array_keys(self::STATUSES) as $status) {
            $counts[$status] = $rows->where('status', $status)->count();
        }

        return $counts;
    }

    /**
     * @param  Collection<int, LedgerRow>  $rows
     * @return array{owed_to_me: float, i_owe: float}
     */
    private function openTotals(Collection $rows): array
    {
        return [
            'owed_to_me' => round((float) $rows->where('sign', 1)->sum('left'), 2),
            'i_owe' => round((float) $rows->where('sign', -1)->sum('left'), 2),
        ];
    }
}
