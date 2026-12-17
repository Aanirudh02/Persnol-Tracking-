<?php

namespace App\Services;

use App\Models\FamilyMember;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use Illuminate\Support\Facades\DB;

/**
 * Personal expenses keep the family member as a name, so a new name has to reach them too.
 */
class FamilyMemberNameService
{
    /**
     * A member with this name; one that was deleted comes back.
     */
    public function add(int $userId, string $name): FamilyMember
    {
        $member = FamilyMember::withTrashed()->where('user_id', $userId)->whereRaw('LOWER(TRIM(name)) = ?', [FamilyMoneyService::key($name)])->orderByRaw('deleted_at IS NOT NULL')->first();
        if ($member !== null) {
            $member->restore();

            return $member;
        }

        return FamilyMember::create(['user_id' => $userId, 'name' => trim($name)]);
    }

    public function isTaken(int $userId, string $name, ?int $except = null): bool
    {
        return FamilyMoneyService::key($name) === FamilyMoneyService::key(PersonalExpensePayer::ME)
            || FamilyMember::query()->where('user_id', $userId)->when($except, fn ($query) => $query->whereKeyNot($except))->whereRaw('LOWER(TRIM(name)) = ?', [FamilyMoneyService::key($name)])->exists();
    }

    /**
     * Done by, Done to and the people of shared bills get the new name.
     *
     * @return int how many expenses the person paid, alone or with others
     */
    public function rename(int $userId, string $from, string $to): int
    {
        $key = FamilyMoneyService::key($from);

        return DB::transaction(function () use ($userId, $key, $to): int {
            $own = fn () => PersonalExpense::withTrashed()->where('user_id', $userId);
            $payers = PersonalExpensePayer::query()->whereIn('personal_expense_id', $own()->select('id'))->whereRaw('LOWER(TRIM(name)) = ?', [$key]);
            $shared = (clone $payers)->distinct()->pluck('personal_expense_id');
            $alone = $own()->whereRaw('LOWER(TRIM(done_by)) = ?', [$key])->pluck('id');

            $payers->update(['name' => $to]);
            $own()->whereRaw('LOWER(TRIM(done_by)) = ?', [$key])->update(['done_by' => $to]);
            $own()->whereRaw('LOWER(TRIM(done_to)) = ?', [$key])->update(['done_to' => $to]);

            return $shared->merge($alone)->unique()->count();
        });
    }
}
