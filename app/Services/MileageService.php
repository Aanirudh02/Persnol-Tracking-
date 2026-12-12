<?php

namespace App\Services;

use App\Models\FuelEntry;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MileageService
{
    public function recompute(Vehicle $vehicle): ?float
    {
        $samples = $this->history($vehicle)->pluck('kmpl')->all();

        if ($samples === []) {
            return null;
        }

        $avg = round(array_sum($samples) / count($samples), 2);
        $vehicle->update(['actual_mileage_kmpl' => $avg]);

        return $avg;
    }

    /**
     * Fill-to-fill mileage: the km between two fills with an odometer reading, divided by the
     * litres of the later fill. Oldest first. Nothing is written.
     *
     * @return Collection<int, array{fuel_entry_id: int, date: Carbon, from_odometer: int, to_odometer: int, km: int, litres: float, kmpl: float}>
     */
    public function history(Vehicle $vehicle): Collection
    {
        $fills = FuelEntry::where('vehicle_id', $vehicle->id)
            ->whereNotNull('odometer')
            ->where('odometer', '>', 0)
            ->whereNotNull('litres')
            ->where('litres', '>', 0)
            ->orderBy('odometer')
            ->get();

        $samples = collect();
        for ($i = 1; $i < $fills->count(); $i++) {
            $prev = $fills[$i - 1];
            $curr = $fills[$i];
            $km = (int) $curr->odometer - (int) $prev->odometer;
            $litres = (float) $curr->litres;
            if ($km > 0 && $litres > 0) {
                $samples->push([
                    'fuel_entry_id' => $curr->id,
                    'date' => $curr->date,
                    'from_odometer' => (int) $prev->odometer,
                    'to_odometer' => (int) $curr->odometer,
                    'km' => $km,
                    'litres' => $litres,
                    'kmpl' => $km / $litres,
                ]);
            }
        }

        return $samples;
    }
}
