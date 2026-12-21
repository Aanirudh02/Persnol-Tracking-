<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Services\CloudinaryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OdometerReading extends Model
{
    use HasAttachments, SoftDeletes;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'odometer_group_id',
        'reading_type',
        'odometer_km',
        'reading_date',
        'reading_time',
        'trip_name',
        'source_location',
        'destination',
        'distance_km',
        'duration_minutes',
        'avg_speed_kmh',
        'odometer_image',
        'notes',
    ];

    protected $casts = [
        'odometer_km' => 'decimal:2',
        'distance_km' => 'decimal:2',
        'avg_speed_kmh' => 'decimal:2',
        'duration_minutes' => 'integer',
        'reading_date' => 'date',
    ];

    public function legacyImageColumn(): string
    {
        return 'odometer_image';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(OdometerGroup::class, 'odometer_group_id')->withTrashed();
    }

    /**
     * Get the accessible full image URL.
     */
    public function getImageUrlAttribute(): ?string
    {
        return CloudinaryService::url($this->odometer_image);
    }

    /**
     * Add the previous reading (km + date) of the same vehicle to each row,
     * so the log can show "previous → this entry (+distance)".
     */
    public function scopeWithPreviousReading(Builder $query): Builder
    {
        $previous = fn (string $column) => DB::table('odometer_readings as prev')
            ->select('prev.'.$column)
            ->whereColumn('prev.user_id', 'odometer_readings.user_id')
            ->whereColumn('prev.vehicle_id', 'odometer_readings.vehicle_id')
            ->whereNull('prev.deleted_at')
            ->whereRaw(self::earlierThanCurrentSql())
            ->orderByDesc('prev.reading_date')
            ->orderByRaw("COALESCE(prev.reading_time, '00:00:00') DESC")
            ->orderByDesc('prev.id')
            ->limit(1);

        return $query->addSelect([
            'previous_odometer_km' => $previous('odometer_km'),
            'previous_reading_date' => $previous('reading_date'),
        ]);
    }

    /**
     * Distance between this reading and the previous reading of the same vehicle.
     */
    public function getDistanceFromPreviousAttribute(): ?float
    {
        if ($this->previous_odometer_km === null) {
            return null;
        }

        return round((float) $this->odometer_km - (float) $this->previous_odometer_km, 2);
    }

    /**
     * Latest reading recorded for a vehicle.
     */
    public static function latestForVehicle(int $userId, ?int $vehicleId): ?self
    {
        return static::query()
            ->where('user_id', $userId)
            ->when(
                $vehicleId,
                fn (Builder $q) => $q->where('vehicle_id', $vehicleId),
                fn (Builder $q) => $q->whereNull('vehicle_id')
            )
            ->latestFirst()
            ->first();
    }

    /**
     * Newest first: by date, then time, then the order they were typed.
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('reading_date')
            ->orderByRaw("COALESCE(reading_time, '00:00:00') DESC")
            ->orderByDesc('id');
    }

    /**
     * Readings that end a ride with a distance.
     */
    public function scopeDrivenLegs(Builder $query): Builder
    {
        return $query->where('reading_type', '!=', 'source')->where('distance_km', '>', 0);
    }

    /**
     * How far one reading may move on from the last one of the same vehicle before it looks like
     * readings were skipped: a full tank's range when the tank and mileage are known, else five
     * usual legs of this vehicle (at least 150 km), else 300 km.
     */
    public static function unusualJumpKm(int $userId, ?Vehicle $vehicle): float
    {
        return self::tankRangeKm($vehicle) ?? self::jumpFromLegs(static::query()
            ->where('user_id', $userId)
            ->when(
                $vehicle,
                fn (Builder $q) => $q->where('vehicle_id', $vehicle->id),
                fn (Builder $q) => $q->whereNull('vehicle_id')
            )
            ->drivenLegs()
            ->latest('id')
            ->limit(30)
            ->pluck('distance_km'));
    }

    /**
     * How far a full tank goes, when the tank and the mileage are known.
     */
    public static function tankRangeKm(?Vehicle $vehicle): ?float
    {
        $tankLitres = (float) ($vehicle?->tank_capacity_litres ?? 0);
        $kmpl = (float) ($vehicle?->actual_mileage_kmpl ?: $vehicle?->default_mileage_kmpl ?: 0);

        return $tankLitres > 0 && $kmpl > 0 ? round($tankLitres * $kmpl, 1) : null;
    }

    /**
     * Five usual legs (at least 150 km), or 300 km while there are fewer than three.
     *
     * @param  Collection<int, mixed>  $distances
     */
    public static function jumpFromLegs(Collection $distances): float
    {
        if ($distances->count() < 3) {
            return 300.0;
        }

        return max(150.0, round(5 * (float) $distances->map(fn ($km): float => (float) $km)->median(), 1));
    }

    private static function earlierThanCurrentSql(): string
    {
        $prevTime = "COALESCE(prev.reading_time, '00:00:00')";
        $currentTime = "COALESCE(odometer_readings.reading_time, '00:00:00')";

        return '(prev.reading_date < odometer_readings.reading_date'
            ." OR (prev.reading_date = odometer_readings.reading_date AND {$prevTime} < {$currentTime})"
            ." OR (prev.reading_date = odometer_readings.reading_date AND {$prevTime} = {$currentTime} AND prev.id < odometer_readings.id))";
    }
}
