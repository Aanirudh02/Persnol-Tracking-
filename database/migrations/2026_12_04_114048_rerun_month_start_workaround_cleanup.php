<?php

use App\Models\AuditLog;
use App\Models\DailyBalance;
use App\Models\User;
use App\Services\DailyRegisterService;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The 1st of a month used to open at the closing of an older saved register day, and
 * editing an opening had no effect, so the gap was entered as an adjustment instead.
 * Openings now carry over correctly, which would count that gap twice. Remove an
 * adjustment on the 1st only when it exactly equals that gap.
 *
 * Rerun after the carry-over was corrected; the first run used the wrong opening.
 *
 * Safety: a day is changed only when an adjustment matches the gap to the paisa and
 * the opening is not a manual one; adjustments already removed by hand are left
 * alone. The original row is saved to audit_logs before it changes, in the same
 * transaction, and `down()` puts the originals back.
 */
return new class extends Migration
{
    private const BACKUP_REASON = 'Data fix: month-start workaround adjustment removed (rerun)';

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
                if (! $user || ! is_array($balance->categories_data)) {
                    return;
                }

                $date = $balance->record_date->toDateString();
                $staleSnapshot = DailyBalance::query()
                    ->where('user_id', $user->id)
                    ->whereDate('record_date', '<', $date)
                    ->orderByDesc('record_date')
                    ->first();
                $computedDay = $service->getRegisterForDate($user, Carbon::parse($date))['categories'] ?? [];

                $originalData = $balance->categories_data;
                $categoriesData = $originalData;
                $fixedCategories = [];
                foreach ($categoriesData as $category => $data) {
                    $adjustment = (float) ($data['adjustment'] ?? 0);
                    $staleOpening = $staleSnapshot?->categories_data[$category]['closing'] ?? null;
                    $correctOpening = $computedDay[$category]['automatic_opening'] ?? null;

                    if (abs($adjustment) < 0.01 || $staleOpening === null || $correctOpening === null || ! empty($data['is_opening_manual'])) {
                        continue;
                    }

                    $gap = (float) $correctOpening - (float) $staleOpening;
                    if (abs($gap) >= 0.01 && abs($gap - $adjustment) < 0.01) {
                        $categoriesData[$category]['adjustment'] = 0.0;
                        $categoriesData[$category]['opening'] = round((float) $correctOpening, 2);
                        $fixedCategories[$category] = $adjustment;
                    }
                }

                if ($fixedCategories === []) {
                    return;
                }

                DB::transaction(function () use ($balance, $originalData, $categoriesData, $fixedCategories): void {
                    // Recheck inside the transaction: change it only if nobody edited it meanwhile
                    $current = DailyBalance::query()->lockForUpdate()->find($balance->id);
                    if (! $current || $current->categories_data != $originalData) {
                        return;
                    }

                    AuditLog::query()->create([
                        'user_id' => $current->user_id,
                        'module' => 'daily_balance',
                        'record_id' => $current->id,
                        'action' => 'data_fix',
                        'old_values' => ['categories_data' => $originalData, 'manual_adjustment' => (float) $current->manual_adjustment],
                        'new_values' => ['removed_adjustments' => $fixedCategories],
                        'reason' => self::BACKUP_REASON,
                    ]);

                    $current->categories_data = $categoriesData;
                    $current->manual_adjustment = collect($categoriesData)->sum(fn (array $data): float => (float) ($data['adjustment'] ?? 0));
                    $current->save();
                });

                Log::info('Data fix: removed month-start workaround adjustment', ['daily_balance_id' => $balance->id, 'date' => $date, 'removed' => $fixedCategories]);
            });
    }

    /**
     * Put back each register day's original figures from the saved backup.
     */
    public function down(): void
    {
        AuditLog::query()
            ->where('module', 'daily_balance')
            ->where('action', 'data_fix')
            ->where('reason', self::BACKUP_REASON)
            ->orderByDesc('id')
            ->get()
            ->each(function (AuditLog $backup): void {
                DB::transaction(function () use ($backup): void {
                    $balance = DailyBalance::query()->find($backup->record_id);
                    if ($balance) {
                        $balance->categories_data = $backup->old_values['categories_data'] ?? $balance->categories_data;
                        $balance->manual_adjustment = $backup->old_values['manual_adjustment'] ?? $balance->manual_adjustment;
                        $balance->save();
                    }
                    $backup->delete();
                });
            });
    }
};
