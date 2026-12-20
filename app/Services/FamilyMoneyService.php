<?php

namespace App\Services;

use App\Models\FamilyCorrection;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Money in hand per family member: started with + taken − given − spent, and what was corrected. Spent is what the
 * member paid in Personal expenses. Nothing here is saved: it is worked out from the moves and expenses each time.
 *
 * @phpstan-type Line array{member: int, date: CarbonInterface, kind: string, text: string, detail: string, amount: float, order: string, url: ?string, correction: ?FamilyCorrection}
 */
class FamilyMoneyService
{
    /**
     * One row per member.
     *
     * @return Collection<int, array{member: FamilyMember, isSet: bool, taken: float, given: float, spent: float, corrected: float, inHand: float, takenFrom: Collection<string, float>, givenTo: Collection<string, float>}>
     */
    public function balances(int $userId): Collection
    {
        $members = $this->members($userId);
        $lines = $this->lines($userId, $members)->groupBy('member');

        return $members->map(function (FamilyMember $member) use ($lines): array {
            $own = $lines[$member->id] ?? collect();
            $sum = fn (string $kind): float => round(abs((float) $own->where('kind', $kind)->sum('amount')), 2);
            $byPerson = fn (string $kind): Collection => $own->where('kind', $kind)->groupBy('text')->map(fn (Collection $group): float => round(abs((float) $group->sum('amount')), 2))->sortDesc();

            return [
                'member' => $member,
                'isSet' => $member->opening_balance !== null,
                'taken' => $sum('taken'),
                'given' => $sum('given'),
                'spent' => $sum('spent'),
                'corrected' => round((float) $own->where('kind', 'corrected')->sum('amount'), 2),
                'inHand' => round((float) $member->opening_balance + (float) $own->sum('amount'), 2),
                'takenFrom' => $byPerson('taken'),
                'givenTo' => $byPerson('given'),
            ];
        });
    }

    /**
     * Every line of one member, latest first, each with the money in hand after it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function history(FamilyMember $member): Collection
    {
        $inHand = (float) $member->opening_balance;

        return $this->lines($member->user_id, collect([$member]))
            ->sortBy('order')
            ->map(function (array $line) use (&$inHand): array {
                $inHand = round($inHand + $line['amount'], 2);

                return [...$line, 'after' => $inHand];
            })
            ->reverse()
            ->values();
    }

    /**
     * What the member has now, as the user counted it. The first time it becomes the starting amount of that day;
     * later the difference is a correction line on that day. Returns the difference, null when it was the first time.
     */
    public function setInHand(FamilyMember $member, float $amount, CarbonInterface $date, ?string $notes = null): ?float
    {
        if ($member->opening_balance === null) {
            // "Started with" is the morning of that day, so what already went in and out on it is taken off again
            $member->forceFill(['opening_balance' => 0, 'opening_as_of' => $date]);
            $today = $this->lines($member->user_id, collect([$member]))->filter(fn (array $line): bool => $line['date']->isSameDay($date))->sum('amount');
            $member->fill(['opening_balance' => round($amount - $today, 2)])->save();

            return null;
        }

        $correction = $member->corrections()->whereDate('date', $date->toDateString())->first() ?? $member->corrections()->make(['user_id' => $member->user_id, 'date' => $date]);
        $correction->fill(['amount' => $amount, 'counted_at' => $date->isToday() ? now() : null, 'notes' => $notes])->save();
        $difference = (float) $this->history($member)->first(fn (array $line): bool => $line['correction']?->is($correction) ?? false)['amount'];
        if ($difference === 0.0) {
            $correction->delete();
        }

        return $difference;
    }

    /**
     * Names that paid personal expenses but are no family member, so no balance counts them.
     *
     * @return Collection<int, array{name: string, count: int, total: float}>
     */
    public function unknownNames(int $userId): Collection
    {
        $known = $this->members($userId)->map(fn (FamilyMember $member): string => self::key($member->name))->push(self::key(PersonalExpensePayer::ME));

        return $this->paid($userId)
            ->reject(fn (array $paid): bool => $known->contains(self::key($paid['name'])))
            ->groupBy(fn (array $paid): string => self::key($paid['name']))
            ->map(fn (Collection $group): array => ['name' => $group->first()['name'], 'count' => $group->count(), 'total' => round((float) $group->sum('amount'), 2)])
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Givers against takers, with totals.
     *
     * @return array{takers: Collection<int, string>, givers: Collection<string, Collection<string, float>>, pairs: Collection<int, array{from: string, to: string, total: float, count: int}>}
     */
    public function whoGaveWhom(int $userId): array
    {
        $moves = FamilyMove::query()->where('user_id', $userId)->with(['fromMember', 'toMember'])->get();
        $total = fn (Collection $group): float => round((float) $group->sum('amount'), 2);

        return [
            'takers' => $moves->map->taker()->unique()->sort()->values(),
            'givers' => $moves->groupBy(fn (FamilyMove $move): string => $move->giver())->map(fn (Collection $group): Collection => $group->groupBy(fn (FamilyMove $move): string => $move->taker())->map($total))->sortKeys(),
            'pairs' => $moves->groupBy(fn (FamilyMove $move): string => $move->giver().'|'.$move->taker())
                ->map(fn (Collection $group): array => ['from' => $group->first()->giver(), 'to' => $group->first()->taker(), 'total' => $total($group), 'count' => $group->count()])
                ->sortByDesc('total')->values(),
        ];
    }

    /**
     * @return Collection<int, FamilyMember>
     */
    public function members(int $userId): Collection
    {
        return FamilyMember::query()->where('user_id', $userId)->orderBy('name')->orderBy('id')->get()->toBase();
    }

    /**
     * The same person, whatever the capital letters.
     */
    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * Moves and spending of these members, from each one's starting date. Two members with one name: the
     * older one gets the spending, so it is never counted twice. A correction is the difference with what the
     * member had just before it.
     *
     * @param  Collection<int, FamilyMember>  $members
     * @return Collection<int, Line>
     */
    private function lines(int $userId, Collection $members): Collection
    {
        $byId = $members->keyBy('id');
        $byName = $this->members($userId)->sortByDesc('id')->keyBy(fn (FamilyMember $member): string => self::key($member->name));
        $corrections = FamilyCorrection::query()->where('user_id', $userId)->whereIn('family_member_id', $byId->keys())->orderBy('date')->get()->toBase();
        $countedAt = $corrections->mapWithKeys(fn (FamilyCorrection $correction): array => [$correction->family_member_id.'|'.$correction->date->toDateString() => $correction->counted_at]);
        $line = function (int $member, CarbonInterface $date, string $kind, string $text, string $detail, float $amount, int $id, ?string $url, ?CarbonInterface $addedAt = null, ?FamilyCorrection $correction = null) use ($countedAt): array {
            // Added later on the day the money was counted: it comes after the correction
            $counted = $countedAt[$member.'|'.$date->toDateString()] ?? null;
            $part = $correction ? '1' : ($counted && $addedAt?->gt($counted) ? '2' : '0');

            return [
                'member' => $member, 'date' => $date, 'kind' => $kind, 'text' => $text, 'detail' => $detail, 'amount' => $amount,
                'order' => $date->toDateString().$part.($kind === 'spent' ? '2' : '1').str_pad((string) $id, 12, '0', STR_PAD_LEFT), 'url' => $url, 'correction' => $correction,
            ];
        };

        $moves = FamilyMove::query()->where('user_id', $userId)->with(['fromMember', 'toMember'])->get()->flatMap(function (FamilyMove $move) use ($line): array {
            $detail = collect([$move->returns_move_id ? 'Given back' : null, $move->payment_method, $move->notes])->filter()->implode(' · ');

            return array_filter([
                $move->from_member_id ? $line($move->from_member_id, $move->date, 'given', $move->taker(), $detail, -(float) $move->amount, $move->id, null, $move->created_at) : null,
                $move->to_member_id ? $line($move->to_member_id, $move->date, 'taken', $move->giver(), $detail, (float) $move->amount, $move->id, null, $move->created_at) : null,
            ]);
        });
        $spent = $this->paid($userId)
            ->filter(fn (array $paid): bool => $byName->has(self::key($paid['name'])))
            ->map(fn (array $paid): array => $line($byName[self::key($paid['name'])]->id, $paid['date'], 'spent', $paid['text'], $paid['detail'], -$paid['amount'], $paid['id'], $paid['url'], $paid['addedAt']));
        $counted = $corrections->map(fn (FamilyCorrection $correction): array => $line($correction->family_member_id, $correction->date, 'corrected', '', (string) $correction->notes, 0, $correction->id, null, null, $correction));

        $lines = $moves->toBase()->concat($spent)->concat($counted)
            ->filter(fn (array $item): bool => $byId->has($item['member']) && ($byId[$item['member']]->opening_as_of === null || $item['date']->gte($byId[$item['member']]->opening_as_of)))
            ->sortBy('order')
            ->values();
        $inHand = $byId->map(fn (FamilyMember $member): float => (float) $member->opening_balance)->all();

        return $lines->map(function (array $item) use (&$inHand): array {
            if ($item['correction'] !== null) {
                $item['amount'] = round((float) $item['correction']->amount - $inHand[$item['member']], 2);
            }
            $inHand[$item['member']] = round($inHand[$item['member']] + $item['amount'], 2);

            return $item;
        });
    }

    /**
     * Who paid what in Personal expenses. A bill several people paid counts for each with what they paid;
     * refunds and money paid back leave less.
     *
     * @return Collection<int, array{id: int, addedAt: ?CarbonInterface, name: string, date: CarbonInterface, text: string, detail: string, amount: float, url: string}>
     */
    private function paid(int $userId): Collection
    {
        return PersonalExpense::query()
            ->where('user_id', $userId)
            ->where(fn (Builder $query) => $query->whereNull('is_archived')->orWhere('is_archived', false))
            ->with(['payers', 'moneyBacks', 'category.parent'])
            ->get()
            ->toBase()
            ->flatMap(function (PersonalExpense $expense): array {
                $row = [
                    'id' => $expense->id,
                    'addedAt' => $expense->created_at,
                    'date' => $expense->date,
                    'text' => $expense->description ?: ($expense->category?->name ?? 'Personal expense'),
                    'detail' => collect([$expense->category?->label, filled($expense->done_to) ? 'for '.$expense->done_to : null, $expense->is_approximate ? 'approx' : null])->filter()->implode(' · '),
                    'url' => $expense->is_approximate ? route('approximations.index') : route('personal-expenses.show', $expense),
                ];

                return $expense->payers->isNotEmpty()
                    ? $expense->payers->map(fn (PersonalExpensePayer $payer): array => [...$row, 'name' => $payer->name, 'amount' => $payer->paid()])->all()
                    : [[...$row, 'name' => $expense->done_by ?: PersonalExpensePayer::ME, 'amount' => $expense->netAmount()]];
            });
    }
}
