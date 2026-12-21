<?php

namespace App\Http\Controllers;

use App\Models\DailyRecord;
use App\Models\ScooterTrip;
use App\Models\Vehicle;
use App\Services\CloudinaryService;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\MapsUnavailableException;
use App\Services\TripDistanceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScooterController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $activeTrip = ScooterTrip::where('user_id', $user->id)
            ->where('status', 'ongoing')
            ->latest()
            ->first();

        $vehicles = Vehicle::where('user_id', $user->id)->orderByDesc('is_default')->orderBy('name')->get();
        $defaultVehicle = Vehicle::defaultFor($user->id);

        $selectedType = array_key_exists((string) $request->query('vehicle_type'), Vehicle::TYPES) ? (string) $request->query('vehicle_type') : null;
        $selectedVehicle = $request->filled('vehicle_id') ? $vehicles->firstWhere('id', $request->integer('vehicle_id')) : null;
        if ($selectedVehicle) {
            $selectedType ??= $selectedVehicle->vehicle_type;
        }

        $vehiclesInView = match (true) {
            $selectedVehicle !== null => collect([$selectedVehicle]),
            $selectedType !== null => $vehicles->where('vehicle_type', $selectedType)->values(),
            default => $vehicles,
        };
        $vehicleIds = ($selectedVehicle || $selectedType) ? $vehiclesInView->pluck('id')->all() : null;

        $completedTrips = fn () => $this->onVehicles(
            ScooterTrip::where('user_id', $user->id)->where('status', 'completed'),
            $vehicleIds,
            $defaultVehicle?->id
        );

        $trips = $completedTrips()
            ->with('vehicle')
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->paginate(15)
            ->withQueryString();

        $totalDistance = (float) $completedTrips()->sum('distance_km');
        $totalTrips = $completedTrips()->count();
        $totalDuration = (int) $completedTrips()->sum('duration_minutes');
        $totalLitres = (float) $completedTrips()->sum('estimated_litres');
        $totalFuelCost = (float) $completedTrips()->sum('estimated_fuel_cost');

        $lastOdometers = Vehicle::lastOdometers($user->id);
        $odometerByVehicle = $vehiclesInView
            ->filter(fn (Vehicle $vehicle) => isset($lastOdometers[$vehicle->id]))
            ->map(fn (Vehicle $vehicle) => ['vehicle' => $vehicle, 'km' => $lastOdometers[$vehicle->id]])
            ->values();

        return view('scooter.trips.index', compact(
            'activeTrip',
            'trips',
            'totalDistance',
            'totalTrips',
            'totalDuration',
            'totalLitres',
            'totalFuelCost',
            'odometerByVehicle',
            'vehicles',
            'vehiclesInView',
            'defaultVehicle',
            'selectedType',
            'selectedVehicle'
        ));
    }

    public function plan(Request $request): View
    {
        $userId = $request->user()->id;
        $vehicles = Vehicle::where('user_id', $userId)->active()->orderByDesc('is_default')->orderBy('name')->get();

        // The vehicle chosen on the Trips tabs comes along; else the first of the chosen type; else the default
        $chosenType = (string) $request->query('vehicle_type');
        $defaultVehicle = $vehicles->firstWhere('id', $request->integer('vehicle_id'))
            ?? $vehicles->firstWhere('vehicle_type', $chosenType)
            ?? $vehicles->firstWhere('id', Vehicle::defaultFor($userId)?->id)
            ?? $vehicles->first();

        $vehicleFacts = $this->vehicleFacts($vehicles, $userId);

        return view('scooter.trips.plan', compact('vehicles', 'defaultVehicle', 'vehicleFacts'));
    }

    /**
     * Trips of the given vehicles; trips with no vehicle belong to the default vehicle.
     *
     * @param  array<int, int>|null  $vehicleIds  null = every vehicle
     */
    private function onVehicles(Builder $query, ?array $vehicleIds, ?int $defaultVehicleId): Builder
    {
        if ($vehicleIds === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($vehicleIds, $defaultVehicleId) {
            $inner->whereIn('vehicle_id', $vehicleIds);
            if ($defaultVehicleId !== null && in_array($defaultVehicleId, $vehicleIds, true)) {
                $inner->orWhereNull('vehicle_id');
            }
        });
    }

    /**
     * Mileage, latest fuel price and last odometer of each vehicle, for the trip form's preview.
     *
     * @return array<int, array{mileage: float, price: float|null, odometer: float|null, title: string}>
     */
    private function vehicleFacts(Collection $vehicles, int $userId): array
    {
        $lastOdometers = Vehicle::lastOdometers($userId);

        return $vehicles->mapWithKeys(fn (Vehicle $vehicle) => [$vehicle->id => [
            'mileage' => $vehicle->effectiveMileage(),
            'price' => $vehicle->latestFuelPrice(),
            'odometer' => $lastOdometers[$vehicle->id] ?? null,
            'title' => $vehicle->rideTitle(),
        ]])->all();
    }

    public function storePlanned(Request $request, TripDistanceService $distanceService, MapProviderInterface $maps)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'from_label' => 'required|string|max:255',
            'to_label' => 'required|string|max:255',
            'start_latitude' => 'nullable|numeric',
            'start_longitude' => 'nullable|numeric',
            'end_latitude' => 'nullable|numeric',
            'end_longitude' => 'nullable|numeric',
            'start_address' => 'nullable|string|max:255',
            'end_address' => 'nullable|string|max:255',
            'to_and_fro' => 'nullable|boolean',
            'vehicle_id' => 'nullable|exists:vehicles,id',
            'purpose' => 'nullable|string|max:100',
            'date' => 'nullable|date|before_or_equal:today',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time' => 'required|date_format:H:i,H:i:s',
            'notes' => 'nullable|string',
            'stops' => 'nullable|json',
        ]);

        $date = $validated['date'] ?? Carbon::today()->toDateString();
        $this->checkTripHasEnded($date, $validated['start_time'], $validated['end_time']);
        $dailyRecord = DailyRecord::forUserOnDate($request->user()->id, $date);

        $vehicle = Vehicle::where('user_id', $request->user()->id)->find($validated['vehicle_id'] ?? 0)
            ?? Vehicle::defaultFor($request->user()->id);
        $stops = ! empty($validated['stops']) ? json_decode($validated['stops'], true) : [];

        $startLat = filled($validated['start_latitude'] ?? null) ? $validated['start_latitude'] : null;
        $startLng = filled($validated['start_longitude'] ?? null) ? $validated['start_longitude'] : null;
        $endLat = filled($validated['end_latitude'] ?? null) ? $validated['end_latitude'] : null;
        $endLng = filled($validated['end_longitude'] ?? null) ? $validated['end_longitude'] : null;
        $fromLabel = $validated['from_label'];
        $toLabel = $validated['to_label'];

        [$startLat, $startLng, $startAddress] = $this->resolvePlace(
            $maps,
            $fromLabel,
            $startLat,
            $startLng,
            $validated['start_address'] ?? null,
            'start'
        );
        if ($startLat === null) {
            return back()->withInput()->with('error', 'Could not find start location. Type Goldwins Chinniyampalayam 641062 and pick a suggestion.');
        }

        [$endLat, $endLng, $endAddress] = $this->resolvePlace(
            $maps,
            $toLabel,
            $endLat,
            $endLng,
            $validated['end_address'] ?? null,
            'end'
        );
        if ($endLat === null) {
            return back()->withInput()->with('error', 'Could not find end location. Type Tex Park Road Nehru Nagar West 641014 and pick a suggestion.');
        }

        $start = ['lat' => (float) $startLat, 'lng' => (float) $startLng];
        $end = ['lat' => (float) $endLat, 'lng' => (float) $endLng];

        $calc = $distanceService->calculate(
            $start,
            $end,
            is_array($stops) ? $stops : [],
            $request->boolean('to_and_fro'),
            $vehicle,
            $request->user()->id
        );

        if ($calc['distance_km'] === null) {
            return back()->withInput()->with('error', 'Could not calculate distance between these places. Try different locations.');
        }

        $trip = new ScooterTrip([
            'user_id' => $request->user()->id,
            'vehicle_id' => $vehicle?->id,
            'daily_record_id' => $dailyRecord->id,
            'title' => $validated['title'] ?? $vehicle?->rideTitle() ?? 'Scooter Ride',
            'from_label' => $fromLabel,
            'to_label' => $toLabel,
            'date' => $date,
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'start_latitude' => $startLat,
            'start_longitude' => $startLng,
            'end_latitude' => $endLat,
            'end_longitude' => $endLng,
            'start_address' => $startAddress,
            'end_address' => $endAddress,
            'to_and_fro' => $request->boolean('to_and_fro'),
            'stops' => $stops,
            'purpose' => $validated['purpose'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'one_way_km' => $calc['one_way_km'],
            'distance_km' => $calc['distance_km'],
            'distance_source' => $calc['distance_source'],
            'estimated_litres' => $calc['estimated_litres'],
            'estimated_fuel_cost' => $calc['estimated_fuel_cost'],
        ]);
        $trip->calculateDuration();
        $trip->save();

        $msg = 'Trip logged: '.$calc['one_way_km'].' km one way';
        if ($request->boolean('to_and_fro')) {
            $msg .= ' · '.$calc['distance_km'].' km round trip';
        }
        $msg .= ' · Mileage '.($vehicle?->effectiveMileage() ?? 40).' km/L · ~'.($calc['estimated_litres'] ?? 0).' L.';
        $msg .= $this->estimateNote($calc['distance_source']);

        return redirect()->route('scooter.index')->with('success', $msg);
    }

    public function create(): View
    {
        return view('scooter.trips.create');
    }

    public function startTrip(Request $request)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'from_label' => 'nullable|string|max:255',
            'to_label' => 'nullable|string|max:255',
            'start_latitude' => 'nullable|numeric',
            'start_longitude' => 'nullable|numeric',
            'start_address' => 'nullable|string|max:255',
            'to_and_fro' => 'nullable|boolean',
            'stops' => 'nullable|json',
            'notes' => 'nullable|string',
            'vehicle_id' => 'nullable|exists:vehicles,id',
            'purpose' => 'nullable|string|max:100',
        ]);

        $today = Carbon::today()->toDateString();
        $dailyRecord = DailyRecord::forUserOnDate($request->user()->id, $today);

        $vehicleId = $validated['vehicle_id'] ?? Vehicle::defaultFor($request->user()->id)?->id;

        $trip = ScooterTrip::create([
            'user_id' => $request->user()->id,
            'vehicle_id' => $vehicleId,
            'daily_record_id' => $dailyRecord->id,
            'title' => $validated['title'] ?? 'Scooter Ride',
            'from_label' => $validated['from_label'] ?? null,
            'to_label' => $validated['to_label'] ?? null,
            'date' => $today,
            'start_time' => Carbon::now()->format('H:i:s'),
            'start_latitude' => $validated['start_latitude'] ?? null,
            'start_longitude' => $validated['start_longitude'] ?? null,
            'start_address' => $validated['start_address'] ?? ($validated['from_label'] ?? 'Current Location'),
            'to_and_fro' => $request->boolean('to_and_fro'),
            'stops' => ! empty($validated['stops']) ? json_decode($validated['stops'], true) : null,
            'notes' => $validated['notes'] ?? null,
            'purpose' => $validated['purpose'] ?? null,
            'status' => 'ongoing',
        ]);

        return redirect()->route('scooter.index')->with('success', 'Trip started! Safe riding!');
    }

    public function endTrip(Request $request, ScooterTrip $trip, TripDistanceService $distanceService)
    {
        if ($trip->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'end_latitude' => 'nullable|numeric',
            'end_longitude' => 'nullable|numeric',
            'end_address' => 'nullable|string|max:255',
            'to_label' => 'nullable|string|max:255',
            'odometer_reading' => 'nullable|integer',
            'speedometer_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'notes' => 'nullable|string',
        ]);

        $imagePath = null;
        if ($request->hasFile('speedometer_image')) {
            $imagePath = app(CloudinaryService::class)->upload($request->file('speedometer_image'), 'speedometers');
        }

        $trip->end_time = Carbon::now()->format('H:i:s');
        $trip->end_latitude = $validated['end_latitude'] ?? null;
        $trip->end_longitude = $validated['end_longitude'] ?? null;
        $trip->end_address = $validated['end_address'] ?? ($validated['to_label'] ?? 'Destination');
        if (! empty($validated['to_label'])) {
            $trip->to_label = $validated['to_label'];
        }
        $trip->odometer_reading = $validated['odometer_reading'] ?? null;
        if ($imagePath) {
            $trip->speedometer_image = $imagePath;
        }
        if (! empty($validated['notes'])) {
            $trip->notes = ($trip->notes ? $trip->notes."\n" : '').$validated['notes'];
        }

        $trip->status = 'completed';
        $trip->calculateDistance($distanceService);
        $trip->calculateDuration();
        $trip->save();

        return redirect()->route('scooter.index')->with(
            'success',
            "Trip ended! {$trip->distance_km} km (~{$trip->estimated_litres} L).".$this->estimateNote($trip->distance_source)
        );
    }

    public function edit(Request $request, ScooterTrip $trip): View
    {
        if ($trip->user_id !== $request->user()->id) {
            abort(403);
        }

        $vehicles = Vehicle::where('user_id', $request->user()->id)->orderByDesc('is_default')->orderBy('name')->get();
        $defaultVehicle = $trip->vehicle ?? Vehicle::defaultFor($request->user()->id);
        $vehicleFacts = $this->vehicleFacts($vehicles, $request->user()->id);

        return view('scooter.trips.edit', compact('trip', 'vehicles', 'defaultVehicle', 'vehicleFacts'));
    }

    public function update(Request $request, ScooterTrip $trip, TripDistanceService $distanceService, MapProviderInterface $maps)
    {
        if ($trip->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'from_label' => 'required|string|max:255',
            'to_label' => 'required|string|max:255',
            'start_latitude' => 'nullable|numeric',
            'start_longitude' => 'nullable|numeric',
            'end_latitude' => 'nullable|numeric',
            'end_longitude' => 'nullable|numeric',
            'start_address' => 'nullable|string|max:255',
            'end_address' => 'nullable|string|max:255',
            'to_and_fro' => 'nullable|boolean',
            'vehicle_id' => 'nullable|exists:vehicles,id',
            'date' => 'nullable|date|before_or_equal:today',
            'start_time' => 'nullable|date_format:H:i,H:i:s',
            'end_time' => 'nullable|date_format:H:i,H:i:s',
            'notes' => 'nullable|string',
            'stops' => 'nullable|json',
        ]);

        // The form shows hours and minutes: a time that was not changed keeps its saved value
        $newTimes = array_filter(
            ['start_time' => $validated['start_time'] ?? null, 'end_time' => $validated['end_time'] ?? null],
            fn (?string $time, string $field): bool => filled($time) && substr($time, 0, 5) !== substr((string) $trip->{$field}, 0, 5),
            ARRAY_FILTER_USE_BOTH
        );
        $date = isset($validated['date']) ? Carbon::parse($validated['date'])->toDateString() : $trip->date->toDateString();
        if ($newTimes !== [] || $date !== $trip->date->toDateString()) {
            $this->checkTripHasEnded($date, $newTimes['start_time'] ?? $trip->start_time, $newTimes['end_time'] ?? $trip->end_time);
        }

        $stops = ! empty($validated['stops']) ? json_decode($validated['stops'], true) : ($trip->stops ?? []);
        $stops = is_array($stops) ? $stops : [];

        $vehicle = Vehicle::where('user_id', $request->user()->id)->find($validated['vehicle_id'] ?? $trip->vehicle_id ?? 0)
            ?? Vehicle::defaultFor($request->user()->id);

        [$startLat, $startLng, $startAddress] = $this->resolvePlace(
            $maps,
            $validated['from_label'],
            $validated['start_latitude'] ?? null,
            $validated['start_longitude'] ?? null,
            $validated['start_address'] ?? null,
            'start'
        );
        if ($startLat === null) {
            return back()->withInput()->with('error', 'Could not find start location. Pick a suggestion or use a clearer address.');
        }

        [$endLat, $endLng, $endAddress] = $this->resolvePlace(
            $maps,
            $validated['to_label'],
            $validated['end_latitude'] ?? null,
            $validated['end_longitude'] ?? null,
            $validated['end_address'] ?? null,
            'end'
        );
        if ($endLat === null) {
            return back()->withInput()->with('error', 'Could not find end location. Pick a suggestion or use a clearer address.');
        }

        $calc = $distanceService->calculate(
            ['lat' => (float) $startLat, 'lng' => (float) $startLng],
            ['lat' => (float) $endLat, 'lng' => (float) $endLng],
            $stops,
            $request->boolean('to_and_fro'),
            $vehicle,
            $request->user()->id
        );

        if ($calc['distance_km'] === null) {
            return back()->withInput()->with('error', 'Could not calculate distance between these places.');
        }

        $trip->fill([
            ...$newTimes,
            'vehicle_id' => $vehicle?->id,
            'title' => $validated['title'] ?? $trip->title,
            'from_label' => $validated['from_label'],
            'to_label' => $validated['to_label'],
            'date' => $validated['date'] ?? $trip->date,
            'start_latitude' => $startLat,
            'start_longitude' => $startLng,
            'end_latitude' => $endLat,
            'end_longitude' => $endLng,
            'start_address' => $startAddress,
            'end_address' => $endAddress,
            'to_and_fro' => $request->boolean('to_and_fro'),
            'stops' => $stops,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'one_way_km' => $calc['one_way_km'],
            'distance_km' => $calc['distance_km'],
            'distance_source' => $calc['distance_source'],
            'estimated_litres' => $calc['estimated_litres'],
            'estimated_fuel_cost' => $calc['estimated_fuel_cost'],
        ]);
        if ($newTimes !== []) {
            $trip->calculateDuration();
        }
        $trip->save();

        return redirect()->route('scooter.index')->with(
            'success',
            'Trip updated: '.$calc['distance_km'].' km · ~'.($calc['estimated_litres'] ?? 0).' L.'.$this->estimateNote($calc['distance_source'])
        );
    }

    public function destroy(Request $request, ScooterTrip $trip)
    {
        if ($trip->user_id !== $request->user()->id) {
            abort(403);
        }

        $trip->delete();

        return redirect()->route('scooter.index')->with('success', 'Trip deleted.');
    }

    private function estimateNote(?string $distanceSource): string
    {
        return $distanceSource === 'haversine' ? ' The route server did not answer, so the distance is a straight-line estimate.' : '';
    }

    /**
     * A logged trip is one already done. An end before the start means it went past midnight.
     */
    private function checkTripHasEnded(string $date, ?string $start, ?string $end): void
    {
        if ($end === null) {
            return;
        }

        $day = Carbon::parse($date)->toDateString();
        $endsAt = Carbon::parse($day.' '.$end);
        if ($start !== null && $endsAt->lt(Carbon::parse($day.' '.$start))) {
            $endsAt->addDay();
        }

        if ($endsAt->isFuture()) {
            throw ValidationException::withMessages(['end_time' => 'This trip has not ended yet. Log it after it is over.']);
        }
    }

    /**
     * @return array{0: float|null, 1: float|null, 2: string|null}
     */
    protected function resolvePlace(
        MapProviderInterface $maps,
        string $label,
        mixed $lat,
        mixed $lng,
        ?string $address,
        string $kind
    ): array {
        if (filled($lat) && filled($lng)) {
            return [(float) $lat, (float) $lng, $address ?: $label];
        }

        try {
            $hits = $maps->searchPlaces($label);
        } catch (MapsUnavailableException $exception) {
            throw ValidationException::withMessages([($kind === 'start' ? 'from_label' : 'to_label') => $exception->getMessage()]);
        }
        if ($hits === []) {
            return [null, null, null];
        }

        return [(float) $hits[0]['lat'], (float) $hits[0]['lng'], $hits[0]['label']];
    }
}
