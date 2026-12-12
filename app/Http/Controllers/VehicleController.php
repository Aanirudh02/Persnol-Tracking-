<?php

namespace App\Http\Controllers;

use App\Models\FuelEntry;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Vehicle;
use App\Services\MileageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VehicleController extends Controller
{
    /**
     * Compact list: one row per vehicle with its mileage and last odometer.
     */
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $vehicles = Vehicle::where('user_id', $userId)->orderByDesc('is_active')->orderByDesc('is_default')->orderBy('name')->get();
        $lastOdometer = $this->lastOdometers($userId);

        // Type tabs (Scooty / Bike / Car), then one vehicle, like the Petrol page
        $selectedType = array_key_exists((string) $request->query('vehicle_type'), Vehicle::TYPES) ? (string) $request->query('vehicle_type') : null;
        $selectedVehicleId = $vehicles->firstWhere('id', $request->integer('vehicle_id'))?->id;
        $shown = $vehicles
            ->when($selectedType, fn ($list) => $list->where('vehicle_type', $selectedType))
            ->when($selectedVehicleId, fn ($list) => $list->where('id', $selectedVehicleId))
            ->values();

        return view('vehicles.index', compact('vehicles', 'shown', 'lastOdometer', 'selectedType', 'selectedVehicleId'));
    }

    public function create(Request $request): View
    {
        $type = array_key_exists((string) $request->query('vehicle_type'), Vehicle::TYPES) ? (string) $request->query('vehicle_type') : 'scooty';

        return view('vehicles.create', ['vehicle' => new Vehicle(['vehicle_type' => $type, 'fuel_type' => 'Petrol', 'default_mileage_kmpl' => $type === 'car' ? 15 : 40])]);
    }

    /**
     * One vehicle: details, fuel fills, odometer cycles and mileage history.
     */
    public function show(Request $request, Vehicle $vehicle, MileageService $mileageService): View
    {
        $this->authorizeOwner($request, $vehicle);

        // Old rows saved before vehicles existed have no vehicle: they belong to the default one
        $isDefault = Vehicle::defaultFor($request->user()->id)?->id === $vehicle->id;
        $ownRows = fn ($query) => $query->where('user_id', $request->user()->id)
            ->where(fn ($q) => $q->where('vehicle_id', $vehicle->id)->when($isDefault, fn ($q) => $q->orWhereNull('vehicle_id')));

        $fills = $ownRows(FuelEntry::query())->orderByDesc('date')->orderByDesc('id')->limit(15)->get();
        $fuelTotals = $ownRows(FuelEntry::query())->selectRaw('COUNT(*) as fills, COALESCE(SUM(litres), 0) as litres, COALESCE(SUM(amount), 0) as amount')->first();
        $cycles = $ownRows(OdometerGroup::query())->orderByDesc('id')->limit(15)->get();
        $cycleCount = $ownRows(OdometerGroup::query())->count();
        $untrackedBefore = OdometerGroup::untrackedKmBefore($ownRows(OdometerGroup::query())->get(['id', 'start_odometer', 'end_odometer']));
        $mileage = $mileageService->history($vehicle)->reverse()->values();

        return view('vehicles.show', [
            'vehicle' => $vehicle,
            'fills' => $fills,
            'fuelTotals' => $fuelTotals,
            'cycles' => $cycles,
            'cycleCount' => $cycleCount,
            'untrackedBefore' => $untrackedBefore,
            'untrackedKm' => array_sum($untrackedBefore),
            'mileage' => $mileage,
            'lastOdometer' => $this->lastOdometers($request->user()->id, $vehicle->id)[$vehicle->id] ?? null,
        ]);
    }

    public function edit(Request $request, Vehicle $vehicle): View
    {
        $this->authorizeOwner($request, $vehicle);

        return view('vehicles.edit', compact('vehicle'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'make' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'year' => 'nullable|integer|min:1980|max:2100',
            'registration_number' => 'nullable|string|max:50',
            'fuel_type' => 'nullable|string|max:50',
            'default_mileage_kmpl' => 'required|numeric|min:1|max:200',
            'tank_capacity_litres' => 'nullable|numeric|min:0',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'odometer_start' => 'nullable|integer|min:0',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'vehicle_type' => ['nullable', Rule::in(array_keys(Vehicle::TYPES))],
        ]);

        if ($request->boolean('is_default')) {
            Vehicle::where('user_id', $request->user()->id)->update(['is_default' => false]);
        }

        $vehicle = Vehicle::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'is_default' => $request->boolean('is_default'),
            'fuel_type' => $validated['fuel_type'] ?? 'Petrol',
            'vehicle_type' => $validated['vehicle_type'] ?? 'scooty',
            'is_active' => true,
        ]);

        return redirect()->route('vehicles.show', $vehicle)->with('success', 'Vehicle saved.');
    }

    public function update(Request $request, Vehicle $vehicle, MileageService $mileageService)
    {
        $this->authorizeOwner($request, $vehicle);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'make' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'year' => 'nullable|integer|min:1980|max:2100',
            'registration_number' => 'nullable|string|max:50',
            'fuel_type' => 'nullable|string|max:50',
            'default_mileage_kmpl' => 'required|numeric|min:1|max:200',
            'tank_capacity_litres' => 'nullable|numeric|min:0',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'odometer_start' => 'nullable|integer|min:0',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'vehicle_type' => ['nullable', Rule::in(array_keys(Vehicle::TYPES))],
        ]);

        if ($request->boolean('is_default')) {
            Vehicle::where('user_id', $request->user()->id)->where('id', '!=', $vehicle->id)->update(['is_default' => false]);
        }

        $vehicle->update([
            ...$validated,
            'is_default' => $request->boolean('is_default'),
            'vehicle_type' => $validated['vehicle_type'] ?? $vehicle->vehicle_type,
        ]);

        $mileageService->recompute($vehicle);

        return redirect()->route('vehicles.show', $vehicle)->with('success', 'Vehicle updated.');
    }

    /**
     * Switch a vehicle off (hidden from new entries, history kept) or back on.
     */
    public function toggleActive(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorizeOwner($request, $vehicle);

        $vehicle->update(['is_active' => ! $vehicle->is_active]);

        return back()->with('success', $vehicle->is_active ? "{$vehicle->name} is active again." : "{$vehicle->name} is now inactive. Its history is kept.");
    }

    public function destroy(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOwner($request, $vehicle);

        $vehicle->delete();

        return redirect()->route('vehicles.index')->with('success', 'Vehicle removed.');
    }

    /**
     * The highest odometer seen for each vehicle, in a reading or a fuel fill.
     *
     * @return array<int, float>
     */
    private function lastOdometers(int $userId, ?int $vehicleId = null): array
    {
        // Old rows with no vehicle belong to the default vehicle
        // Grouped by the plain column (MySQL and Postgres refuse a bound expression in GROUP BY)
        $defaultId = Vehicle::defaultFor($userId)?->id ?? 0;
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

    private function authorizeOwner(Request $request, Vehicle $vehicle): void
    {
        if ($vehicle->user_id !== $request->user()->id) {
            abort(403);
        }
    }
}
