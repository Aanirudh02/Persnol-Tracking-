<?php

namespace App\Services;

use App\Models\Saving;
use App\Models\SavingsGoal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Savings goals with what is saved for each. Money withdrawn no longer counts as saved.
 *
 * @phpstan-type Progress array{goal: ?SavingsGoal, name: string, saved: float, target: ?float, left: ?float, percent: int, months: ?int, monthly: ?float, isLate: bool}
 */
class SavingsGoalService
{
    /**
     * Goals by date (no date last), then the names used in savings that have no target yet.
     *
     * @return Collection<int, Progress>
     */
    public function progress(int $userId): Collection
    {
        $saved = Saving::query()->where('user_id', $userId)->whereNotNull('goal_or_category')->where('goal_or_category', '!=', '')->get()
            ->groupBy(fn (Saving $saving): string => $this->key($saving->goal_or_category));
        $goals = SavingsGoal::query()->where('user_id', $userId)->orderBy('name')->get()
            ->sortBy(fn (SavingsGoal $goal): string => $goal->target_date?->toDateString() ?? '9999');
        $names = $goals->mapWithKeys(fn (SavingsGoal $goal): array => [$this->key($goal->name) => true]);

        return $goals->map(fn (SavingsGoal $goal): array => $this->row($goal, $goal->name, $saved[$this->key($goal->name)] ?? collect()))
            ->concat($saved->diffKeys($names)->map(fn (Collection $savings): array => $this->row(null, trim($savings->first()->goal_or_category), $savings)))
            ->values();
    }

    /**
     * Savings keep to the goal when it gets another name.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(SavingsGoal $goal, array $values): void
    {
        DB::transaction(function () use ($goal, $values): void {
            if ($goal->name !== $values['name']) {
                Saving::query()->where('user_id', $goal->user_id)->whereRaw('LOWER(TRIM(goal_or_category)) = ?', [$this->key($goal->name)])->update(['goal_or_category' => $values['name']]);
            }
            $goal->update($values);
        });
    }

    /**
     * @param  Collection<int, Saving>  $savings
     * @return Progress
     */
    private function row(?SavingsGoal $goal, string $name, Collection $savings): array
    {
        $saved = round((float) $savings->sum(fn (Saving $saving): float => $saving->netAvailable()), 2);
        $target = $goal ? (float) $goal->target_amount : null;
        $left = $target === null ? null : round(max(0, $target - $saved), 2);
        $isLate = $left > 0 && $goal?->target_date?->lt(today());
        // The running month and the month of the date both count
        $months = $left > 0 && $goal?->target_date && ! $isLate
            ? ($goal->target_date->year - today()->year) * 12 + $goal->target_date->month - today()->month + 1
            : null;

        return [
            'goal' => $goal,
            'name' => $name,
            'saved' => $saved,
            'target' => $target,
            'left' => $left,
            'percent' => $target > 0 ? (int) min(100, floor($saved / $target * 100)) : 0,
            'months' => $months,
            'monthly' => $months ? ceil($left / $months) : null,
            'isLate' => (bool) $isLate,
        ];
    }

    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
