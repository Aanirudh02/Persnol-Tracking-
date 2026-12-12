<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class OdometerGroup extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'title',
        'status',
        'start_fuel_entry_id',
        'end_fuel_entry_id',
        'start_odometer',
        'end_odometer',
        'total_km',
        'total_litres',
        'total_fuel_cost',
        'calculated_mileage',
        'cost_per_km',
        'notes',
    ];

    protected $casts = [
        'start_odometer' => 'decimal:2',
        'end_odometer' => 'decimal:2',
        'total_km' => 'decimal:2',
        'total_litres' => 'decimal:2',
        'total_fuel_cost' => 'decimal:2',
        'calculated_mileage' => 'decimal:2',
        'cost_per_km' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function startFuelEntry(): BelongsTo
    {
        return $this->belongsTo(FuelEntry::class, 'start_fuel_entry_id')->withTrashed();
    }

    public function endFuelEntry(): BelongsTo
    {
        return $this->belongsTo(FuelEntry::class, 'end_fuel_entry_id')->withTrashed();
    }

    public function readings(): HasMany
    {
        return $this->hasMany(OdometerReading::class)->orderBy('id', 'asc');
    }

    /**
     * Data used by the "Add / Edit Petrol" modal (passed to JS as safe JSON).
     *
     * @return array{id: int, action: string, title: string, end_fuel_entry_id: int|null, start_fuel_entry_id: int|null, total_litres: float|null, total_fuel_cost: float|null, notes: string, vehicle_id: int|null, total_km: float|null}
     */
    public function fuelModalPayload(): array
    {
        return [
            'id' => $this->id,
            'action' => route('odometer.groups.update', $this),
            'title' => (string) $this->title,
            'end_fuel_entry_id' => $this->end_fuel_entry_id,
            'start_fuel_entry_id' => $this->start_fuel_entry_id,
            'total_litres' => $this->total_litres !== null ? (float) $this->total_litres : null,
            'total_fuel_cost' => $this->total_fuel_cost !== null ? (float) $this->total_fuel_cost : null,
            'notes' => (string) ($this->notes ?? ''),
            'vehicle_id' => $this->vehicle_id,
            'total_km' => $this->total_km !== null ? (float) $this->total_km : null,
        ];
    }

    /**
     * The currently active cycle for a vehicle. Legacy cycles without a vehicle
     * are treated as belonging to whichever vehicle is asked for.
     */
    public static function activeFor(int $userId, ?int $vehicleId): ?self
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->where(function ($query) use ($vehicleId): void {
                $query->whereNull('vehicle_id');
                if ($vehicleId) {
                    $query->orWhere('vehicle_id', $vehicleId);
                }
            })
            ->orderByRaw('CASE WHEN vehicle_id IS NULL THEN 1 ELSE 0 END')
            ->latest('id')
            ->first();
    }

    /**
     * Km between each cycle and the one before it of the same vehicle that no cycle covers (readings
     * that were skipped). They are never part of any cycle's distance, mileage or cost.
     *
     * @param  Collection<int, self>  $cycles  every cycle of one vehicle
     * @return array<int, float> cycle id => untracked km just before that cycle started
     */
    public static function untrackedKmBefore(Collection $cycles): array
    {
        $gaps = [];
        $coveredUpTo = null;

        $ordered = $cycles
            ->filter(fn (self $cycle) => $cycle->start_odometer !== null)
            ->sort(fn (self $a, self $b) => [(float) $a->start_odometer, $a->id] <=> [(float) $b->start_odometer, $b->id]);

        foreach ($ordered as $cycle) {
            $start = (float) $cycle->start_odometer;
            if ($coveredUpTo !== null && $start - $coveredUpTo > 0) {
                $gaps[$cycle->id] = round($start - $coveredUpTo, 2);
            }
            $coveredUpTo = max($coveredUpTo ?? 0.0, (float) ($cycle->end_odometer ?? $cycle->start_odometer));
        }

        return $gaps;
    }

    /**
     * Recalculate and update the summary metrics and leg distances for this cycle.
     */
    public function recalculateSummary(): void
    {
        $readings = $this->readings()->get();
        if ($readings->isEmpty()) {
            return;
        }

        $prevKm = null;
        foreach ($readings as $r) {
            if ($r->reading_type === 'source' || $prevKm === null) {
                $r->distance_km = 0;
            } else {
                $r->distance_km = max(0, round((float) $r->odometer_km - $prevKm, 2));
                if ($r->duration_minutes && $r->duration_minutes > 0 && $r->distance_km > 0) {
                    $calcSpeed = round($r->distance_km / ($r->duration_minutes / 60), 2);
                    $r->avg_speed_kmh = ($calcSpeed > 999.99) ? null : $calcSpeed;
                }
            }
            $r->saveQuietly();
            $prevKm = (float) $r->odometer_km;
        }

        $first = $readings->first();
        $last = $readings->last();

        $this->start_odometer = (float) $first->odometer_km;

        if ($readings->count() > 1 && ($this->status === 'completed' || $last->reading_type === 'ending')) {
            $this->end_odometer = (float) $last->odometer_km;
            $this->total_km = max(0, round($this->end_odometer - $this->start_odometer, 2));
        } elseif ($this->end_odometer && $this->end_odometer >= $this->start_odometer) {
            $this->total_km = max(0, round((float) $this->end_odometer - $this->start_odometer, 2));
        }

        // Resolve fuel consumed and calculate mileage
        $litres = 0;
        $cost = 0;

        if ($this->end_fuel_entry_id) {
            $endFuel = FuelEntry::withTrashed()->find($this->end_fuel_entry_id);
            if ($endFuel) {
                $litres = (float) $endFuel->litres;
                $cost = (float) $endFuel->amount;
            }
        } elseif ($this->total_litres && (float) $this->total_litres > 0) {
            $litres = (float) $this->total_litres;
            $cost = (float) ($this->total_fuel_cost ?? 0);
        }

        if ($litres > 0) {
            $this->total_litres = $litres;
            $this->total_fuel_cost = $cost;
            $this->calculated_mileage = $this->total_km > 0 ? round($this->total_km / $litres, 2) : 0;
            $this->cost_per_km = ($this->total_km > 0 && $cost > 0) ? round($cost / $this->total_km, 2) : 0;
        } else {
            $this->calculated_mileage = null;
            $this->cost_per_km = null;
        }

        $this->save();
    }
}
