<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Every vehicle keeps its own odometer log and petrol fills. The records saved before vehicles
 * existed belong to the TVS Scooty Pep+: name it "Scooty Pep+" (type Scooty) and give it every
 * petrol fill, odometer reading, odometer cycle and trip that still has no vehicle.
 *
 * The Pep+ is the vehicle whose name or model contains "pep", else the default vehicle, else the
 * oldest one; a user with vehicle-less records but no vehicle gets one. It is only renamed when its
 * name is a generic one ("Scooter", "Scooty", "TVS Pep+", ...) or already mentions Pep.
 *
 * Safety: money amounts, dates and totals are not touched, so totals and Daily Cash Register
 * closings stay the same. Only rows whose vehicle_id is still empty change, each inside a
 * transaction and backed up to audit_logs first; `down()` puts back exactly what this changed.
 */
return new class extends Migration
{
    private const REASON = 'Data fix: default vehicle named Scooty Pep+ and given its records';

    private const NAME = 'Scooty Pep+';

    private const GENERIC_NAMES = ['scooter', 'scooty', 'pep', 'pep+', 'tvs pep', 'tvs pep+', 'scooty pep', 'scooty pep+', 'tvs scooty pep+', 'my scooter', 'vehicle'];

    /** @var array<string, string> table => audit module */
    private const RECORD_TABLES = [
        'fuel_entries' => 'fuel',
        'odometer_readings' => 'odometer_reading',
        'odometer_groups' => 'odometer_group',
        'scooter_trips' => 'scooter_trip',
    ];

    public function up(): void
    {
        $tables = array_filter(self::RECORD_TABLES, fn (string $module, string $table) => Schema::hasTable($table) && Schema::hasColumn($table, 'vehicle_id'), ARRAY_FILTER_USE_BOTH);

        $userIds = collect(array_keys($tables))
            ->flatMap(fn (string $table) => DB::table($table)->whereNull('vehicle_id')->distinct()->pluck('user_id'))
            ->merge(DB::table('vehicles')->distinct()->pluck('user_id'))
            ->filter()
            ->unique()
            ->values();

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            $vehicleId = $this->pepVehicleId($userId);
            $hasLooseRecords = collect(array_keys($tables))->contains(fn (string $table) => DB::table($table)->where('user_id', $userId)->whereNull('vehicle_id')->exists());

            if ($vehicleId === null) {
                if (! $hasLooseRecords) {
                    continue;
                }
                $vehicleId = $this->createPep($userId);
            } else {
                $this->namePep($userId, $vehicleId);
            }

            foreach ($tables as $table => $module) {
                $this->assignLooseRows($table, $module, $userId, $vehicleId);
            }

            Log::info('Data fix: records without vehicle given to Scooty Pep+', ['user_id' => $userId, 'vehicle_id' => $vehicleId]);
        }
    }

    /**
     * Put back what up() changed, if nobody changed it since.
     */
    public function down(): void
    {
        AuditLog::query()
            ->where('action', 'data_fix')
            ->where('reason', self::REASON)
            ->orderByDesc('id')
            ->get()
            ->each(function (AuditLog $backup): void {
                DB::transaction(function () use ($backup): void {
                    $table = array_search($backup->module, self::RECORD_TABLES, true);

                    if ($table !== false) {
                        DB::table($table)->where('id', $backup->record_id)->where('vehicle_id', $backup->new_values['vehicle_id'] ?? null)->update(['vehicle_id' => null]);
                    } elseif ($backup->module === 'vehicle' && $backup->old_values === null) {
                        $inUse = collect(array_keys(self::RECORD_TABLES))
                            ->contains(fn (string $recordTable) => Schema::hasColumn($recordTable, 'vehicle_id') && DB::table($recordTable)->where('vehicle_id', $backup->record_id)->exists());
                        if (! $inUse) {
                            DB::table('vehicles')->where('id', $backup->record_id)->delete();
                        }
                    } elseif ($backup->module === 'vehicle') {
                        DB::table('vehicles')->where('id', $backup->record_id)->where('name', self::NAME)->update($backup->old_values);
                    }

                    $backup->delete();
                });
            });
    }

    private function pepVehicleId(int $userId): ?int
    {
        $vehicles = DB::table('vehicles')->where('user_id', $userId);

        $vehicleId = (clone $vehicles)->where(fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', ['%pep%'])->orWhereRaw('LOWER(model) LIKE ?', ['%pep%']))->orderByDesc('is_default')->orderBy('id')->value('id')
            ?? (clone $vehicles)->where('is_default', true)->orderBy('id')->value('id')
            ?? (clone $vehicles)->orderBy('id')->value('id');

        return $vehicleId === null ? null : (int) $vehicleId;
    }

    private function namePep(int $userId, int $vehicleId): void
    {
        $vehicle = DB::table('vehicles')->where('id', $vehicleId)->first();
        $name = strtolower(trim((string) $vehicle->name));
        if ($vehicle->name === self::NAME || ! (in_array($name, self::GENERIC_NAMES, true) || str_contains($name, 'pep'))) {
            return;
        }

        DB::transaction(function () use ($userId, $vehicle): void {
            AuditLog::query()->create([
                'user_id' => $userId,
                'module' => 'vehicle',
                'record_id' => $vehicle->id,
                'action' => 'data_fix',
                'old_values' => ['name' => $vehicle->name, 'vehicle_type' => $vehicle->vehicle_type],
                'new_values' => ['name' => self::NAME, 'vehicle_type' => 'scooty'],
                'reason' => self::REASON,
            ]);
            DB::table('vehicles')->where('id', $vehicle->id)->update(['name' => self::NAME, 'vehicle_type' => 'scooty', 'updated_at' => now()]);
        });
    }

    private function createPep(int $userId): int
    {
        return DB::transaction(function () use ($userId): int {
            $vehicleId = (int) DB::table('vehicles')->insertGetId([
                'user_id' => $userId,
                'name' => self::NAME,
                'vehicle_type' => 'scooty',
                'make' => 'TVS',
                'model' => 'Pep+',
                'fuel_type' => 'Petrol',
                'default_mileage_kmpl' => 45,
                'is_default' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditLog::query()->create([
                'user_id' => $userId,
                'module' => 'vehicle',
                'record_id' => $vehicleId,
                'action' => 'data_fix',
                'old_values' => null,
                'new_values' => ['name' => self::NAME],
                'reason' => self::REASON,
            ]);

            return $vehicleId;
        });
    }

    private function assignLooseRows(string $table, string $module, int $userId, int $vehicleId): void
    {
        $rowIds = DB::table($table)->where('user_id', $userId)->whereNull('vehicle_id')->pluck('id');

        foreach ($rowIds as $rowId) {
            DB::transaction(function () use ($table, $module, $userId, $vehicleId, $rowId): void {
                $updated = DB::table($table)->where('id', $rowId)->whereNull('vehicle_id')->update(['vehicle_id' => $vehicleId]);

                if ($updated === 1) {
                    AuditLog::query()->create([
                        'user_id' => $userId,
                        'module' => $module,
                        'record_id' => $rowId,
                        'action' => 'data_fix',
                        'old_values' => ['vehicle_id' => null],
                        'new_values' => ['vehicle_id' => $vehicleId],
                        'reason' => self::REASON,
                    ]);
                }
            });
        }
    }
};
