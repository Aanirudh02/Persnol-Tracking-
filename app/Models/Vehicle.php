<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'make',
        'model',
        'year',
        'registration_number',
        'fuel_type',
        'default_mileage_kmpl',
        'actual_mileage_kmpl',
        'tank_capacity_litres',
        'purchase_date',
        'purchase_price',
        'odometer_start',
        'is_default',
        'notes',
        'vehicle_type',
        'is_active',
    ];

    /** @var array<string, array{label: string, icon: string}> */
    public const TYPES = [
        'scooty' => ['label' => 'Scooty', 'icon' => '🛵'],
        'bike' => ['label' => 'Bike', 'icon' => '🏍️'],
        'car' => ['label' => 'Car', 'icon' => '🚗'],
    ];

    protected $casts = [
        'year' => 'integer',
        'default_mileage_kmpl' => 'float',
        'actual_mileage_kmpl' => 'float',
        'tank_capacity_litres' => 'float',
        'purchase_date' => 'date',
        'purchase_price' => 'decimal:2',
        'odometer_start' => 'integer',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(ScooterTrip::class);
    }

    public function fuelEntries(): HasMany
    {
        return $this->hasMany(FuelEntry::class);
    }

    /**
     * The newest odometer reading (eager loaded for several vehicles in one query).
     */
    public function latestReading(): HasMany
    {
        return $this->hasMany(OdometerReading::class)->latestFirst()->limit(1);
    }

    /**
     * The last 30 driven legs, for the usual distance of this vehicle.
     */
    public function recentLegs(): HasMany
    {
        return $this->hasMany(OdometerReading::class)->drivenLegs()->latest('id')->limit(30);
    }

    public function effectiveMileage(): float
    {
        return (float) ($this->actual_mileage_kmpl ?: $this->default_mileage_kmpl ?: 40);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function typeIcon(): string
    {
        return self::TYPES[$this->vehicle_type]['icon'] ?? '🛵';
    }

    /**
     * "TVS Pep+ · TN01AB1234", or only the name when there is no registration number.
     */
    public function label(): string
    {
        return $this->registration_number ? "{$this->name} · {$this->registration_number}" : $this->name;
    }

    /**
     * "Scooty ride", "Bike ride" or "Car ride": the title a new trip on this vehicle starts with.
     */
    public function rideTitle(): string
    {
        return (self::TYPES[$this->vehicle_type]['label'] ?? 'Scooty').' ride';
    }

    /**
     * The latest price per litre for this vehicle: its own last priced fill; else the last
     * priced fill with no vehicle or on a vehicle with the same fuel (a new bike has no fills yet).
     */
    public function latestFuelPrice(): ?float
    {
        $pricedFills = fn () => FuelEntry::where('user_id', $this->user_id)
            ->where('price_per_litre', '>', 0)
            ->orderByDesc('date')
            ->orderByDesc('id');

        $sameFuelVehicleIds = static::where('user_id', $this->user_id)
            ->where('fuel_type', $this->fuel_type ?: 'Petrol')
            ->pluck('id');

        $fill = $pricedFills()->where('vehicle_id', $this->id)->first()
            ?? $pricedFills()->where(fn (Builder $query) => $query->whereNull('vehicle_id')->orWhereIn('vehicle_id', $sameFuelVehicleIds))->first();

        return $fill ? (float) $fill->price_per_litre : null;
    }

    /**
     * The highest odometer seen for each vehicle, in an odometer reading or a fuel fill.
     * Old rows with no vehicle belong to the default vehicle.
     *
     * @return array<int, float> vehicle id => km
     */
    public static function lastOdometers(int $userId, ?int $vehicleId = null): array
    {
        // Grouped by the plain column (MySQL and Postgres refuse a bound expression in GROUP BY)
        $defaultId = static::defaultFor($userId)?->id ?? 0;
        $highest = [];
        foreach ([[OdometerReading::query(), 'odometer_km'], [FuelEntry::query(), 'odometer']] as [$query, $column]) {
            $rows = $query->where('user_id', $userId)
                ->select('vehicle_id')
                ->selectRaw("MAX({$column}) as km")
                ->groupBy('vehicle_id')
                ->get();
            foreach ($rows as $row) {
                $ownerId = (int) ($row->vehicle_id ?? $defaultId);
                $highest[$ownerId] = max($highest[$ownerId] ?? 0.0, (float) $row->km);
            }
        }

        return collect($highest)
            ->filter(fn (float $km, int $id) => $km > 0 && ($vehicleId === null || $id === $vehicleId))
            ->all();
    }

    /**
     * The default vehicle, preferring ones that are switched on.
     */
    public static function defaultFor(int $userId): ?self
    {
        return static::where('user_id', $userId)->where('is_default', true)->where('is_active', true)->first()
            ?? static::where('user_id', $userId)->where('is_active', true)->oldest()->first()
            ?? static::where('user_id', $userId)->where('is_default', true)->first()
            ?? static::where('user_id', $userId)->oldest()->first();
    }
}
