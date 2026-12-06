<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Petrol entries are now shown per vehicle. Entries saved without a vehicle go to the
 * owner's TVS Pep+ (a vehicle whose name contains "pep"), else the default vehicle,
 * else the oldest one.
 *
 * Safety: only rows whose vehicle_id is still empty are changed, one by one inside a
 * transaction. Each change is backed up to audit_logs first, and `down()` empties
 * vehicle_id again for exactly those rows.
 */
return new class extends Migration
{
    private const BACKUP_REASON = 'Data fix: petrol entry without vehicle assigned to default vehicle';

    public function up(): void
    {
        $userIds = DB::table('fuel_entries')->whereNull('vehicle_id')->distinct()->pluck('user_id');

        foreach ($userIds as $userId) {
            $vehicleId = $this->targetVehicleId((int) $userId);
            if ($vehicleId === null) {
                continue;
            }

            $entryIds = DB::table('fuel_entries')->where('user_id', $userId)->whereNull('vehicle_id')->pluck('id');

            foreach ($entryIds as $entryId) {
                DB::transaction(function () use ($entryId, $userId, $vehicleId): void {
                    $updated = DB::table('fuel_entries')
                        ->where('id', $entryId)
                        ->whereNull('vehicle_id')
                        ->update(['vehicle_id' => $vehicleId]);

                    if ($updated === 1) {
                        AuditLog::query()->create([
                            'user_id' => $userId,
                            'module' => 'fuel',
                            'record_id' => $entryId,
                            'action' => 'data_fix',
                            'old_values' => ['vehicle_id' => null],
                            'new_values' => ['vehicle_id' => $vehicleId],
                            'reason' => self::BACKUP_REASON,
                        ]);
                    }
                });
            }

            Log::info('Data fix: petrol entries without vehicle assigned', ['user_id' => $userId, 'vehicle_id' => $vehicleId, 'count' => $entryIds->count()]);
        }
    }

    /**
     * Empty the vehicle again on the rows this fix changed, if nobody changed them since.
     */
    public function down(): void
    {
        AuditLog::query()
            ->where('module', 'fuel')
            ->where('action', 'data_fix')
            ->where('reason', self::BACKUP_REASON)
            ->orderByDesc('id')
            ->get()
            ->each(function (AuditLog $backup): void {
                DB::transaction(function () use ($backup): void {
                    DB::table('fuel_entries')
                        ->where('id', $backup->record_id)
                        ->where('vehicle_id', $backup->new_values['vehicle_id'] ?? null)
                        ->update(['vehicle_id' => null]);
                    $backup->delete();
                });
            });
    }

    private function targetVehicleId(int $userId): ?int
    {
        $vehicles = DB::table('vehicles')->where('user_id', $userId);

        $vehicleId = (clone $vehicles)->whereRaw('LOWER(name) LIKE ?', ['%pep%'])->orderBy('id')->value('id')
            ?? (clone $vehicles)->where('is_default', true)->orderBy('id')->value('id')
            ?? (clone $vehicles)->orderBy('id')->value('id');

        return $vehicleId === null ? null : (int) $vehicleId;
    }
};
