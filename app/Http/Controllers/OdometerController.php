<?php

namespace App\Http\Controllers;

use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FuelEntry;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\CloudinaryService;
use App\Services\FuelExpenseService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\View\View;

class OdometerController extends Controller
{
    private const FUEL_MESSAGES = [
        'start_fuel_entry_id.exists' => 'Pick a petrol fill of this vehicle.',
        'end_fuel_entry_id.exists' => 'Pick a petrol fill of this vehicle.',
        'vehicle_id.exists' => 'Pick one of your vehicles.',
    ];

    /**
     * A petrol fill linked to a cycle must be the user's own and of the cycle's vehicle
     * (old fills saved without a vehicle fit any).
     */
    private function fuelOfVehicle(int $userId, ?int $vehicleId): Exists
    {
        return Rule::exists('fuel_entries', 'id')
            ->where('user_id', $userId)
            ->where(fn ($query) => $query->whereNull('vehicle_id')->when($vehicleId, fn ($q) => $q->orWhere('vehicle_id', $vehicleId)));
    }

    /**
     * Display the main Odometer & Mileage dashboard.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        // User vehicles & the vehicle currently being viewed
        $vehicles = Vehicle::where('user_id', $user->id)->orderByDesc('is_default')->orderBy('name')->get();
        $defaultVehicle = Vehicle::defaultFor($user->id);
        $selectedVehicle = $vehicles->firstWhere('id', $request->integer('vehicle_id')) ?? $defaultVehicle;
        $selectedVehicleId = $selectedVehicle?->id;

        // Currently active cycle for the selected vehicle
        $activeGroup = OdometerGroup::activeFor($user->id, $selectedVehicleId);
        $activeGroup?->load(['readings', 'startFuelEntry', 'vehicle']);

        $activeReadings = $activeGroup ? $activeGroup->readings : collect();
        $lastReading = $activeReadings->last();

        $groupsForVehicle = fn () => OdometerGroup::where('user_id', $user->id)
            ->when($selectedVehicleId, fn ($q) => $q->where('vehicle_id', $selectedVehicleId));

        // Past completed cycles
        $completedGroups = $groupsForVehicle()
            ->where('status', 'completed')
            ->with(['startFuelEntry', 'endFuelEntry', 'vehicle'])
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'cycles_page')
            ->withQueryString();

        // Recent fuel entries to link as start or end refuel (across all vehicles, latest first)
        $recentFuelEntries = FuelEntry::where('user_id', $user->id)
            ->with('vehicle')
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        // Per-vehicle statistics
        $totalKmLogged = (float) $groupsForVehicle()->sum('total_km');
        $averageMileage = (float) $groupsForVehicle()
            ->where('status', 'completed')
            ->where('calculated_mileage', '>', 0)
            ->avg('calculated_mileage');
        $bestMileage = (float) $groupsForVehicle()
            ->where('status', 'completed')
            ->max('calculated_mileage');

        // Latest reading of every vehicle, used by the live "previous → this entry" preview
        $vehicles->load([
            'latestReading' => fn ($q) => $q->where('user_id', $user->id),
            'recentLegs' => fn ($q) => $q->where('user_id', $user->id),
        ]);
        $activeCycles = OdometerGroup::where('user_id', $user->id)->where('status', 'active')->latest('id')->get();

        $vehicleSnapshots = $vehicles->mapWithKeys(function (Vehicle $vehicle) use ($activeCycles) {
            $latest = $vehicle->latestReading->first();
            // As OdometerGroup::activeFor(): its own cycle first, else an old one with no vehicle
            $active = $activeCycles->firstWhere('vehicle_id', $vehicle->id) ?? $activeCycles->whereNull('vehicle_id')->first();

            return [$vehicle->id => [
                'name' => $vehicle->name,
                'last_km' => $latest ? (float) $latest->odometer_km : null,
                'last_date' => $latest?->reading_date?->format('d M Y'),
                'last_type' => $latest?->reading_type,
                'has_active_cycle' => (bool) $active,
                'active_title' => $active?->title,
                'jump_limit' => OdometerReading::tankRangeKm($vehicle) ?? OdometerReading::jumpFromLegs($vehicle->recentLegs->pluck('distance_km')),
            ]];
        });

        $latestOdometer = (float) (
            $vehicleSnapshots[$selectedVehicleId]['last_km'] ?? null
            ?? FuelEntry::where('user_id', $user->id)->when($selectedVehicleId, fn ($q) => $q->where('vehicle_id', $selectedVehicleId))->max('odometer')
            ?? 0
        );

        // All readings for the log table, each with the previous reading of the same vehicle
        $readingsQuery = OdometerReading::where('user_id', $user->id)
            ->withPreviousReading()
            ->with(['group', 'vehicle', 'attachments']);

        if ($request->filled('log_vehicle')) {
            $readingsQuery->where('vehicle_id', $request->integer('log_vehicle'));
        }

        if ($request->filled('type')) {
            $readingsQuery->where('reading_type', $request->type);
        }

        if ($request->filled('cycle_id')) {
            $readingsQuery->where('odometer_group_id', $request->cycle_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $readingsQuery->where(function ($q) use ($search) {
                $q->whereLike('trip_name', "%{$search}%")
                    ->orWhereLike('source_location', "%{$search}%")
                    ->orWhereLike('destination', "%{$search}%")
                    ->orWhereLike('notes', "%{$search}%");
            });
        }

        $allReadings = $readingsQuery->orderByDesc('reading_date')
            ->orderByDesc('reading_time')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'log_page')
            ->withQueryString();

        return view('odometer.index', compact(
            'activeGroup',
            'activeReadings',
            'lastReading',
            'completedGroups',
            'recentFuelEntries',
            'vehicles',
            'defaultVehicle',
            'selectedVehicle',
            'vehicleSnapshots',
            'totalKmLogged',
            'averageMileage',
            'bestMileage',
            'latestOdometer',
            'allReadings'
        ));
    }

    /**
     * Store a new reading (Source, Intermediate, or Ending).
     */
    public function store(Request $request, CloudinaryService $cloudinary, AttachmentService $attachments): RedirectResponse
    {
        $user = $request->user();
        $requestedVehicleId = $request->integer('vehicle_id') ?: Vehicle::defaultFor($user->id)?->id;

        $validated = $request->validate([
            'reading_type' => 'required|in:source,intermediate,ending',
            'odometer_km' => 'required|numeric|min:0',
            'reading_date' => 'required|date',
            'reading_time' => 'nullable|date_format:H:i,H:i:s',
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('user_id', $user->id)],
            'trip_name' => 'nullable|string|max:150',
            'source_location' => 'nullable|string|max:255',
            'destination' => 'nullable|string|max:255',
            'start_fuel_entry_id' => ['nullable', $this->fuelOfVehicle($user->id, $requestedVehicleId)],
            'end_fuel_entry_id' => ['nullable', $this->fuelOfVehicle($user->id, $requestedVehicleId)],
            'manual_litres' => 'nullable|numeric|min:0',
            'manual_fuel_cost' => 'nullable|numeric|min:0',
            'duration_minutes' => 'nullable|integer|min:1|max:1440',
            'odometer_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:16384',
            ...AttachmentService::rules(),
            'group_title' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'start_new_cycle' => 'nullable|boolean',
            'cycle_choice' => 'nullable|in:new,continue',
        ], self::FUEL_MESSAGES);

        // Process optional image upload (to Cloudinary or fallback to local public disk)
        try {
            $imagePath = null;
            if ($request->hasFile('odometer_image')) {
                $imagePath = $cloudinary->upload($request->file('odometer_image'), 'odometer');
            } elseif ($uploadedFile = $request->file('odometer_image')) {
                if (! $uploadedFile->isValid()) {
                    return back()->withInput()->with('error', 'Image upload failed: '.$uploadedFile->getErrorMessage().' (Server limit: '.ini_get('upload_max_filesize').')');
                }
            }

            $vehicleId = isset($validated['vehicle_id'])
                ? Vehicle::where('user_id', $user->id)->find($validated['vehicle_id'])?->id
                : null;
            $vehicleId ??= Vehicle::defaultFor($user->id)?->id;
            $date = $validated['reading_date'];
            $time = ! empty($validated['reading_time']) ? Carbon::parse($validated['reading_time'])->format('H:i:s') : Carbon::now()->format('H:i:s');
            $odometerKm = round((float) $validated['odometer_km'], 2);

            // Previous reading of this vehicle — shown back to the user and used to reject typos
            $previousReading = OdometerReading::latestForVehicle($user->id, $vehicleId);
            $previousKm = $previousReading ? (float) $previousReading->odometer_km : null;
            if ($previousKm !== null && $odometerKm < $previousKm && $previousReading->reading_date->lte(Carbon::parse($date))) {
                return back()->withInput()->withErrors([
                    'odometer_km' => "Odometer {$odometerKm} km is lower than the previous reading of {$previousKm} km (".$previousReading->reading_date->format('d M Y').') for this vehicle.',
                ]);
            }
            $previousSummary = $previousKm !== null
                ? ' Previous: '.number_format($previousKm, 1).' km → this entry +'.number_format($odometerKm - $previousKm, 1).' km.'
                : '';

            // Skipped readings: a leg or ending reading can start a new cycle instead, so the km since
            // the last reading fall between cycles and are never counted in any cycle's mileage or cost.
            $cycleChoice = $validated['cycle_choice'] ?? null;
            $startsNewCycle = $request->boolean('start_new_cycle') || $cycleChoice === 'new';
            $skippedKm = null;
            if ($validated['reading_type'] !== 'source' && $previousKm !== null) {
                $jumpKm = round($odometerKm - $previousKm, 2);
                $jumpLimit = OdometerReading::unusualJumpKm($user->id, $vehicleId ? Vehicle::find($vehicleId) : null);
                if (! $startsNewCycle && $cycleChoice !== 'continue' && $jumpKm > $jumpLimit) {
                    return back()->withInput()->withErrors([
                        'cycle_choice' => 'That is '.number_format($jumpKm, 1).' km since the last reading ('.number_format($previousKm, 1).' km). Did you skip readings? Pick Start new cycle or Continue this cycle.',
                    ]);
                }
                if ($startsNewCycle) {
                    $skippedKm = max(0, $jumpKm);
                }
            }
            if ($startsNewCycle && $validated['reading_type'] !== 'source') {
                $validated['start_fuel_entry_id'] = ($validated['start_fuel_entry_id'] ?? null) ?: ($validated['end_fuel_entry_id'] ?? null);
                $validated['trip_name'] = 'New cycle (skipped readings)';
                $validated['reading_type'] = 'source';
            }

            // -------------------------------------------------------------
            // 1. SOURCE READING (Starts a new cycle group)
            // -------------------------------------------------------------
            if ($validated['reading_type'] === 'source') {
                // Close this vehicle's active cycle so the new cycle takes over (other vehicles keep theirs)
                $existingActive = OdometerGroup::where('user_id', $user->id)
                    ->where('status', 'active')
                    ->where(fn ($q) => $q->where('vehicle_id', $vehicleId)->orWhereNull('vehicle_id'))
                    ->get();

                foreach ($existingActive as $active) {
                    $active->status = 'completed';
                    $active->recalculateSummary();
                }

                // Auto-generate title e.g. "Week of 21 Sep – 27 Sep 2026"
                $cDate = Carbon::parse($date);
                $defaultTitle = 'Week of '.$cDate->copy()->startOfWeek()->format('d M').' – '.$cDate->copy()->endOfWeek()->format('d M Y');
                $title = ! empty($validated['group_title']) ? $validated['group_title'] : $defaultTitle;

                $group = OdometerGroup::create([
                    'user_id' => $user->id,
                    'vehicle_id' => $vehicleId,
                    'title' => $title,
                    'status' => 'active',
                    'start_fuel_entry_id' => $validated['start_fuel_entry_id'] ?? null,
                    'start_odometer' => $odometerKm,
                    'notes' => $validated['notes'] ?? null,
                ]);

                $reading = OdometerReading::create([
                    'user_id' => $user->id,
                    'vehicle_id' => $vehicleId,
                    'odometer_group_id' => $group->id,
                    'reading_type' => 'source',
                    'odometer_km' => $odometerKm,
                    'reading_date' => $date,
                    'reading_time' => $time,
                    'trip_name' => ($validated['trip_name'] ?? null) ?: 'Starting Refuel / Cycle Start',
                    'source_location' => null, // Requirement: no source destination for first entry
                    'destination' => null,
                    'distance_km' => 0,
                    'odometer_image' => $imagePath,
                    'notes' => $validated['notes'] ?? null,
                ]);
                $attachments->syncFromRequest($request, $reading, 'odometer', 'odometer');

                $untrackedNote = $skippedKm
                    ? ' The '.number_format($skippedKm, 1).' km since the last reading ('.number_format($previousKm, 1).' km) stay untracked: they count in no cycle\'s mileage or cost.'
                    : $previousSummary;

                return redirect()->route('odometer.index', ['vehicle_id' => $vehicleId])->with(
                    'success',
                    "New cycle \"{$title}\" started with odometer at {$odometerKm} km!{$untrackedNote}"
                );
            }

            // -------------------------------------------------------------
            // Find this vehicle's active cycle for Intermediate or Ending readings
            // -------------------------------------------------------------
            $group = OdometerGroup::activeFor($user->id, $vehicleId);

            if (! $group) {
                return back()->withInput()->with(
                    'error',
                    'No active cycle found for this vehicle. Please record a "Source" reading first to start a cycle.'
                );
            }

            if (! $group->vehicle_id && $vehicleId) {
                $group->update(['vehicle_id' => $vehicleId]);
            }

            $lastReading = $group->readings()->reorder()->latest('id')->first();
            $prevKm = $lastReading ? (float) $lastReading->odometer_km : (float) $group->start_odometer;

            // Calculate delta distance for this trip leg
            $distanceKm = max(0, round($odometerKm - $prevKm, 2));

            // Calculate average speed if duration provided
            $avgSpeed = null;
            if (! empty($validated['duration_minutes']) && $validated['duration_minutes'] > 0 && $distanceKm > 0) {
                $hours = $validated['duration_minutes'] / 60;
                $calcSpeed = round($distanceKm / $hours, 2);
                $avgSpeed = ($calcSpeed > 999.99) ? null : $calcSpeed;
            }

            // -------------------------------------------------------------
            // 2. INTERMEDIATE READING (Trip leg inside the active group)
            // -------------------------------------------------------------
            if ($validated['reading_type'] === 'intermediate') {
                $reading = OdometerReading::create([
                    'user_id' => $user->id,
                    'vehicle_id' => $vehicleId,
                    'odometer_group_id' => $group->id,
                    'reading_type' => 'intermediate',
                    'odometer_km' => $odometerKm,
                    'reading_date' => $date,
                    'reading_time' => $time,
                    'trip_name' => ($validated['trip_name'] ?? null) ?: 'Intermediate Leg',
                    'source_location' => $validated['source_location'] ?? null,
                    'destination' => $validated['destination'] ?? null,
                    'distance_km' => $distanceKm,
                    'duration_minutes' => $validated['duration_minutes'] ?? null,
                    'avg_speed_kmh' => $avgSpeed,
                    'odometer_image' => $imagePath,
                    'notes' => $validated['notes'] ?? null,
                ]);
                $attachments->syncFromRequest($request, $reading, 'odometer', 'odometer');

                $group->recalculateSummary();

                return redirect()->route('odometer.index', ['vehicle_id' => $vehicleId])->with(
                    'success',
                    "Leg recorded! +{$distanceKm} km this entry (previous {$prevKm} km → now {$odometerKm} km)."
                );
            }

            // -------------------------------------------------------------
            // 3. ENDING READING (Closes cycle & computes mileage)
            // -------------------------------------------------------------
            if ($validated['reading_type'] === 'ending') {
                $reading = OdometerReading::create([
                    'user_id' => $user->id,
                    'vehicle_id' => $vehicleId,
                    'odometer_group_id' => $group->id,
                    'reading_type' => 'ending',
                    'odometer_km' => $odometerKm,
                    'reading_date' => $date,
                    'reading_time' => $time,
                    'trip_name' => ($validated['trip_name'] ?? null) ?: 'Final Refuel / Cycle End',
                    'source_location' => $validated['source_location'] ?? null,
                    'destination' => $validated['destination'] ?? null,
                    'distance_km' => $distanceKm,
                    'duration_minutes' => $validated['duration_minutes'] ?? null,
                    'avg_speed_kmh' => $avgSpeed,
                    'odometer_image' => $imagePath,
                    'notes' => $validated['notes'] ?? null,
                ]);
                $attachments->syncFromRequest($request, $reading, 'odometer', 'odometer');

                // Mark group completed and calculate totals
                $group->status = 'completed';
                $group->end_fuel_entry_id = $validated['end_fuel_entry_id'] ?? null;
                $group->end_odometer = $odometerKm;
                $totalKm = max(0, round($odometerKm - (float) $group->start_odometer, 2));
                $group->total_km = $totalKm;

                // Resolve fuel consumed
                $litres = 0;
                $cost = 0;

                if ($group->end_fuel_entry_id) {
                    $endFuel = FuelEntry::find($group->end_fuel_entry_id);
                    if ($endFuel) {
                        $litres = (float) $endFuel->litres;
                        $cost = (float) $endFuel->amount;
                    }
                } elseif (! empty($validated['manual_litres']) && $validated['manual_litres'] > 0) {
                    $litres = (float) $validated['manual_litres'];
                    $cost = (float) ($validated['manual_fuel_cost'] ?? 0);
                }

                if ($litres > 0) {
                    $group->total_litres = $litres;
                    $group->total_fuel_cost = $cost;
                    $group->calculated_mileage = $totalKm > 0 ? round($totalKm / $litres, 2) : 0;
                    $group->cost_per_km = $totalKm > 0 ? round($cost / $totalKm, 2) : 0;
                }

                if (! empty($validated['notes'])) {
                    $group->notes = ($group->notes ? $group->notes."\n" : '').$validated['notes'];
                }

                $group->save();

                $mileageMsg = $group->calculated_mileage
                    ? " Mileage: {$group->calculated_mileage} km/L (₹{$group->cost_per_km}/km)."
                    : '';

                return redirect()->route('odometer.index', ['vehicle_id' => $vehicleId])->with(
                    'success',
                    "Cycle \"{$group->title}\" completed! Total {$totalKm} km travelled.{$mileageMsg} Last leg +{$distanceKm} km."
                );
            }

            return redirect()->route('odometer.index');
        } catch (\Throwable $e) {
            Log::error('Error saving odometer log: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return back()->withInput()->with('error', 'Error saving odometer log: '.$e->getMessage());
        }
    }

    /**
     * Show details of a specific cycle with leg-by-leg timeline.
     */
    public function show(Request $request, OdometerGroup $group): View
    {
        $user = $request->user();
        if ($group->user_id !== $user->id) {
            abort(403);
        }

        $group->load(['readings', 'startFuelEntry', 'endFuelEntry', 'vehicle']);

        $recentFuelEntries = FuelEntry::where('user_id', $user->id)
            ->with('vehicle')
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $vehicles = Vehicle::where('user_id', $user->id)->orderByDesc('is_default')->orderBy('name')->get();

        return view('odometer.show', compact('group', 'recentFuelEntries', 'vehicles'));
    }

    /**
     * Update an existing odometer reading.
     */
    public function updateReading(Request $request, OdometerReading $reading, CloudinaryService $cloudinary, AttachmentService $attachments): RedirectResponse
    {
        if ($reading->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'odometer_km' => 'required|numeric|min:0',
            'reading_date' => 'required|date',
            'reading_time' => 'nullable|date_format:H:i,H:i:s',
            'trip_name' => 'nullable|string|max:150',
            'source_location' => 'nullable|string|max:255',
            'destination' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|min:1|max:1440',
            'odometer_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:16384',
            'notes' => 'nullable|string',
        ]);

        try {
            if ($request->hasFile('odometer_image')) {
                $validated['odometer_image'] = $cloudinary->upload($request->file('odometer_image'), config('services.cloudinary.folder', 'odometer'));
            } elseif ($uploadedFile = $request->file('odometer_image')) {
                if (! $uploadedFile->isValid()) {
                    return back()->withInput()->with('error', 'Image upload failed: '.$uploadedFile->getErrorMessage().' (Server limit: '.ini_get('upload_max_filesize').')');
                }
            }

            if (! empty($validated['reading_time'])) {
                $validated['reading_time'] = Carbon::parse($validated['reading_time'])->format('H:i:s');
            }

            $reading->update($validated);
            $request->validate(AttachmentService::rules());
            $attachments->syncFromRequest($request, $reading, 'odometer', 'odometer');

            if ($reading->group) {
                $reading->group->recalculateSummary();
            }

            return back()->with('success', 'Reading updated successfully!');
        } catch (\Throwable $e) {
            Log::error('Error updating odometer reading: '.$e->getMessage());

            return back()->withInput()->with('error', 'Error updating odometer reading: '.$e->getMessage());
        }
    }

    /**
     * Update cycle title or notes.
     */
    public function updateGroup(Request $request, OdometerGroup $group): RedirectResponse
    {
        $user = $request->user();
        if ($group->user_id !== $user->id) {
            abort(403);
        }

        $cycleVehicleId = $request->integer('vehicle_id') ?: $group->vehicle_id;

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'notes' => 'nullable|string',
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('user_id', $user->id)],
            'status' => 'nullable|in:active,completed',
            'fuel_action' => 'nullable|string|in:link_existing,create_new,manual,unlink',
            'end_fuel_entry_id' => ['nullable', $this->fuelOfVehicle($user->id, $cycleVehicleId)],
            'start_fuel_entry_id' => ['nullable', $this->fuelOfVehicle($user->id, $cycleVehicleId)],
            'manual_litres' => 'nullable|numeric|min:0',
            'manual_fuel_cost' => 'nullable|numeric|min:0',
            'new_fuel_litres' => 'nullable|numeric|min:0.01',
            'new_fuel_amount' => 'nullable|numeric|min:1',
            'new_fuel_date' => 'nullable|date',
            'new_fuel_time' => 'nullable|date_format:H:i,H:i:s',
            'new_fuel_payment_method' => 'nullable|string|max:50',
            'new_fuel_station' => 'nullable|string|max:150',
            'new_fuel_notes' => 'nullable|string',
            'new_fuel_add_as_expense' => 'nullable|boolean',
        ], self::FUEL_MESSAGES);

        $group->title = $validated['title'];
        $group->notes = $validated['notes'] ?? null;
        if (! empty($validated['vehicle_id'])) {
            $group->vehicle_id = (int) $validated['vehicle_id'];
        }
        if (! empty($validated['status'])) {
            $group->status = $validated['status'];
        }

        $fuelAction = $request->input('fuel_action');

        if ($fuelAction === 'create_new' && $request->filled('new_fuel_litres') && $request->filled('new_fuel_amount')) {
            $fuelDate = $request->input('new_fuel_date') ?: Carbon::today()->toDateString();
            $fuelTime = $request->input('new_fuel_time') ? Carbon::parse($request->input('new_fuel_time'))->format('H:i') : Carbon::now()->format('H:i');
            $litres = (float) $request->input('new_fuel_litres');
            $amount = (float) $request->input('new_fuel_amount');
            $pricePerLitre = round($amount / $litres, 2);
            $paymentMethod = $request->input('new_fuel_payment_method') ?: 'UPI';
            $station = $request->input('new_fuel_station');
            $fuelNotes = $request->input('new_fuel_notes') ?: 'Refuel for cycle: '.$group->title;

            $dailyRecord = DailyRecord::forUserOnDate($user->id, $fuelDate);

            $fuel = FuelEntry::create([
                'user_id' => $user->id,
                'vehicle_id' => $group->vehicle_id,
                'daily_record_id' => $dailyRecord->id,
                'date' => $fuelDate,
                'time' => $fuelTime,
                'amount' => $amount,
                'litres' => $litres,
                'price_per_litre' => $pricePerLitre,
                'odometer' => $group->end_odometer ? (int) round($group->end_odometer) : null,
                'petrol_station' => $station,
                'payment_method' => $paymentMethod,
                'notes' => $fuelNotes,
            ]);

            if ($request->boolean('new_fuel_add_as_expense')) {
                $expense = app(FuelExpenseService::class)->alreadyTyped($fuel);
                if ($expense === null) {
                    $fuelCat = ExpenseCategory::firstOrCreate(
                        ['user_id' => $user->id, 'name' => 'Petrol'],
                        ['color' => '#f97316', 'is_archived' => false]
                    );

                    $expense = Expense::create([
                        'user_id' => $user->id,
                        'daily_record_id' => $dailyRecord->id,
                        'category_id' => $fuelCat->id,
                        'amount' => $amount,
                        'date' => $fuelDate,
                        'time' => $fuelTime,
                        'description' => 'Petrol Refuel (Odometer Cycle: '.$group->title.')',
                        'payment_method' => $paymentMethod,
                        'paid_by' => 'Me',
                        'paid_by_type' => 'me',
                    ]);
                }

                $fuel->update(['expense_id' => $expense->id]);
            }

            $group->end_fuel_entry_id = $fuel->id;
        } elseif ($fuelAction === 'unlink') {
            $group->end_fuel_entry_id = null;
            $group->total_litres = null;
            $group->total_fuel_cost = null;
            $group->calculated_mileage = null;
            $group->cost_per_km = null;
        } elseif ($fuelAction === 'manual' || ($request->filled('manual_litres') && ! $request->filled('end_fuel_entry_id'))) {
            $group->end_fuel_entry_id = null;
            $group->total_litres = (float) $request->input('manual_litres', 0);
            $group->total_fuel_cost = (float) $request->input('manual_fuel_cost', 0);
        } elseif ($request->filled('end_fuel_entry_id')) {
            $group->end_fuel_entry_id = (int) $request->input('end_fuel_entry_id');
            $endFuel = FuelEntry::withTrashed()->find($group->end_fuel_entry_id);
            if ($endFuel) {
                $group->total_litres = (float) $endFuel->litres;
                $group->total_fuel_cost = (float) $endFuel->amount;
            }
        }

        if ($request->has('start_fuel_entry_id')) {
            $group->start_fuel_entry_id = $request->filled('start_fuel_entry_id')
                ? (int) $request->input('start_fuel_entry_id')
                : null;
        }

        $group->unsetRelation('endFuelEntry');
        $group->unsetRelation('startFuelEntry');
        $group->save();
        $group->recalculateSummary();

        $mileageSummary = '';
        if ($group->calculated_mileage > 0) {
            $mileageSummary = " · True Mileage: {$group->calculated_mileage} km/L";
            if ($group->cost_per_km > 0) {
                $mileageSummary .= " (₹{$group->cost_per_km}/km)";
            }
        }

        return back()->with('success', "Cycle \"{$group->title}\" updated successfully!{$mileageSummary}");
    }

    /**
     * Delete an individual reading and recalculate group metrics.
     */
    public function destroyReading(Request $request, OdometerReading $reading): RedirectResponse
    {
        if ($reading->user_id !== $request->user()->id) {
            abort(403);
        }

        $group = $reading->group;
        $reading->delete();

        if ($group) {
            $group->recalculateSummary();
        }

        return back()->with('success', 'Odometer reading deleted.');
    }

    /**
     * Delete an entire cycle group.
     */
    public function destroyGroup(Request $request, OdometerGroup $group): RedirectResponse
    {
        if ($group->user_id !== $request->user()->id) {
            abort(403);
        }

        $group->readings()->delete();
        $group->delete();

        return redirect()->route('odometer.index')->with('success', 'Cycle and associated readings deleted.');
    }
}
