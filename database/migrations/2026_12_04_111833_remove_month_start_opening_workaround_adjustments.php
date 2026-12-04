<?php

use App\Models\DailyBalance;
use App\Models\User;
use App\Services\DailyRegisterService;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;

/**
 * The 1st of a month used to open at the closing of an older saved register day, and
 * editing an opening had no effect, so the gap was entered as an adjustment instead.
 * Openings now carry over correctly, which would count that gap twice. Remove an
 * adjustment on the 1st only when it exactly equals that gap.
 */
return new class extends Migration
{
    public function up(): void
    {
        $service = app(DailyRegisterService::class);

        DailyBalance::query()
            ->whereNotNull('categories_data')
            ->orderBy('record_date')
            ->get()
            ->filter(fn (DailyBalance $balance): bool => $balance->record_date->day === 1)
            ->each(function (DailyBalance $balance) use ($service): void {
                $user = User::query()->find($balance->user_id);
                if (! $user) {
                    return;
                }

                $date = $balance->record_date->toDateString();
                $staleSnapshot = DailyBalance::query()
                    ->where('user_id', $user->id)
                    ->whereDate('record_date', '<', $date)
                    ->orderByDesc('record_date')
                    ->first();
                $computedDay = $service->getRegisterForDate($user, Carbon::parse($date))['categories'] ?? [];

                $categoriesData = $balance->categories_data;
                $changed = false;
                foreach ($categoriesData as $category => $data) {
                    $adjustment = (float) ($data['adjustment'] ?? 0);
                    $staleOpening = $staleSnapshot?->categories_data[$category]['closing'] ?? null;
                    $correctOpening = $computedDay[$category]['automatic_opening'] ?? null;

                    if ($adjustment == 0.0 || $staleOpening === null || $correctOpening === null || ! empty($data['is_opening_manual'])) {
                        continue;
                    }

                    if (abs(((float) $correctOpening - (float) $staleOpening) - $adjustment) < 0.01) {
                        $categoriesData[$category]['adjustment'] = 0.0;
                        $categoriesData[$category]['opening'] = round((float) $correctOpening, 2);
                        $changed = true;
                    }
                }

                if ($changed) {
                    $balance->categories_data = $categoriesData;
                    $balance->manual_adjustment = collect($categoriesData)->sum(fn (array $data): float => (float) ($data['adjustment'] ?? 0));
                    $balance->save();
                }
            });
    }

    public function down(): void
    {
        //
    }
};
