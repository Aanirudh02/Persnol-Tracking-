<x-app-layout title="Odometer & Mileage Cycles">
    <div class="space-y-6">
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-7 h-7 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9" stroke-width="2"></circle>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v5l3 3"></path>
                    </svg>
                    <span>Odometer & Mileage Cycles</span>
                </h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                    Track odometer readings, daily trip legs, and calculate true full-tank mileage (km/L) and cost per km.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('petrol.index') }}" class="px-3.5 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition shadow-sm">
                    ⛽ Petrol Log
                </a>
                <a href="#quick-record" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm shadow-sm transition">
                    + Record Reading
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-900 dark:text-emerald-200 text-sm flex items-center justify-between">
                <span>{{ session('success') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 dark:text-emerald-400 hover:text-emerald-900">&times;</button>
            </div>
        @endif

        @if(session('error'))
            <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-900 dark:text-rose-200 text-sm flex items-center justify-between">
                <span>{{ session('error') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="text-rose-700 dark:text-rose-400 hover:text-rose-900">&times;</button>
            </div>
        @endif

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-900 dark:text-rose-200 text-sm flex items-start justify-between">
                <div>
                    <div class="font-bold flex items-center gap-1.5 mb-1">
                        <span>⚠️</span>
                        <span>Upload or Validation Error:</span>
                    </div>
                    <ul class="list-disc list-inside text-xs space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-rose-700 dark:text-rose-400 hover:text-rose-900 font-bold ml-2">&times;</button>
            </div>
        @endif

        <!-- Vehicle Switcher: type tabs, then each vehicle of that type -->
        @if($vehicles->isNotEmpty())
            <x-vehicle-tabs :vehicles="$vehicles" route="odometer.index" :allow-all="false" :selected-type="$selectedVehicle?->vehicle_type" :selected-vehicle-id="$selectedVehicle?->id" />
        @endif

        <!-- High-level Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Latest Odometer</span>
                <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1">
                    {{ number_format($latestOdometer, 1) }} <span class="text-sm font-medium text-slate-400">km</span>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $selectedVehicle?->name ?? 'Current' }} meter reading</p>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Tracked</span>
                <div class="text-2xl font-bold text-sky-600 dark:text-sky-400 mt-1">
                    {{ number_format($totalKmLogged, 1) }} <span class="text-sm font-medium text-slate-400">km</span>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $selectedVehicle?->name ?? 'All' }} cycles</p>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Avg Mileage</span>
                <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ $averageMileage > 0 ? number_format($averageMileage, 1) : '—' }} 
                    @if($averageMileage > 0)
                        <span class="text-sm font-medium text-slate-400">km/L</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Real-world full-tank average</p>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Best Mileage</span>
                <div class="text-2xl font-bold text-purple-600 dark:text-purple-400 mt-1">
                    {{ $bestMileage > 0 ? number_format($bestMileage, 1) : '—' }}
                    @if($bestMileage > 0)
                        <span class="text-sm font-medium text-slate-400">km/L</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Personal record efficiency</p>
            </div>
        </div>

        <!-- ACTIVE CYCLE BANNER -->
        @if($activeGroup)
            <div class="p-6 rounded-2xl bg-gradient-to-br from-indigo-900 via-slate-900 to-indigo-950 text-white shadow-lg space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-indigo-800/60 pb-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                Active Cycle
                            </span>
                            <h2 class="text-xl font-bold tracking-tight text-white">{{ $activeGroup->title }}</h2>
                        </div>
                        <p class="text-xs text-indigo-200 mt-1">
                            Vehicle: <strong class="text-white">{{ $activeGroup->vehicle?->name ?? 'Default Vehicle' }}</strong> · 
                            Started at: <strong class="text-white">{{ number_format($activeGroup->start_odometer, 1) }} km</strong> 
                            @if($activeGroup->startFuelEntry)
                                · Linked refuel: ₹{{ number_format($activeGroup->startFuelEntry->amount, 0) }} ({{ $activeGroup->startFuelEntry->litres }} L)
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="switchToTab('intermediate')" class="px-3.5 py-2 rounded-xl bg-indigo-500 hover:bg-indigo-400 text-white text-xs font-semibold transition cursor-pointer">
                            + Add Trip Leg
                        </button>
                        <button type="button" onclick="switchToTab('ending')" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold transition cursor-pointer">
                            🏁 End Cycle & Refuel
                        </button>
                    </div>
                </div>

                <!-- Distance Progress in Active Cycle -->
                @php
                    $cycleDistance = $lastReading ? max(0, round($lastReading->odometer_km - $activeGroup->start_odometer, 2)) : 0;
                @endphp
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-white/5 p-4 rounded-xl border border-white/10">
                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-indigo-300">Start Odometer</span>
                        <div class="text-lg font-bold text-white mt-0.5">{{ number_format($activeGroup->start_odometer, 1) }} km</div>
                    </div>
                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-indigo-300">Current Odometer</span>
                        <div class="text-lg font-bold text-white mt-0.5">{{ number_format($lastReading?->odometer_km ?? $activeGroup->start_odometer, 1) }} km</div>
                    </div>
                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-emerald-300">Distance Travelled</span>
                        <div class="text-lg font-bold text-emerald-400 mt-0.5">+{{ number_format($cycleDistance, 1) }} km</div>
                    </div>
                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-indigo-300">Trip Legs</span>
                        <div class="text-lg font-bold text-white mt-0.5">{{ $activeReadings->count() }} recorded</div>
                    </div>
                </div>

                <!-- Timeline of Legs in Active Cycle -->
                <div class="space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-indigo-300">Cycle Timeline & Legs</h3>
                    <div class="space-y-2 max-h-96 overflow-y-auto pr-1">
                        @foreach($activeReadings as $reading)
                            <div class="p-3 rounded-xl bg-white/10 hover:bg-white/15 border border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs transition">
                                <div class="flex items-center gap-3">
                                    <span class="w-8 h-8 rounded-lg flex items-center justify-center font-bold text-sm {{ $reading->reading_type === 'source' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : ($reading->reading_type === 'ending' ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40' : 'bg-sky-500/20 text-sky-300 border border-sky-500/40') }}">
                                        {{ $reading->reading_type === 'source' ? 'S' : ($reading->reading_type === 'ending' ? 'E' : 'L') }}
                                    </span>
                                    <div>
                                        <div class="font-semibold text-white flex items-center gap-2">
                                            <span>{{ $reading->trip_name ?: ucfirst($reading->reading_type) }}</span>
                                            @if($reading->source_location || $reading->destination)
                                                <span class="text-indigo-300 text-[11px]">
                                                    ({{ $reading->source_location ?: '—' }} &rarr; {{ $reading->destination ?: '—' }})
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-indigo-200 text-[11px] mt-0.5">
                                            {{ \Carbon\Carbon::parse($reading->reading_date)->format('d M') }} · {{ $reading->reading_time ? \Carbon\Carbon::parse($reading->reading_time)->format('h:i A') : '' }}
                                            @if($reading->duration_minutes)
                                                · {{ $reading->duration_minutes }} mins
                                            @endif
                                            @if($reading->avg_speed_kmh)
                                                · Avg {{ $reading->avg_speed_kmh }} km/h
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-3 self-end sm:self-center">
                                    <div class="text-right">
                                        <div class="font-bold text-white text-sm">{{ number_format($reading->odometer_km, 1) }} km</div>
                                        @php
                                            $startOdo = (float) ($activeGroup->start_odometer ?? $activeReadings->first()?->odometer_km ?? 0);
                                            $cumulativeKm = max(0, round((float) $reading->odometer_km - $startOdo, 1));
                                        @endphp
                                        @if($reading->reading_type === 'source')
                                            <div class="text-slate-400 text-[11px]">Start Anchor</div>
                                        @elseif($reading->distance_km > 0)
                                            <div class="text-[11px] font-medium flex items-center justify-end gap-1.5 whitespace-nowrap">
                                                <span class="text-emerald-400 font-semibold">+{{ number_format($reading->distance_km, 1) }} km leg</span>
                                                <span class="text-slate-400">·</span>
                                                <span class="text-slate-300 font-normal">{{ number_format($cumulativeKm, 1) }} km total</span>
                                            </div>
                                        @endif
                                    </div>

                                    @if($reading->image_url)
                                        <button type="button" onclick="openPhotoModal('{{ $reading->image_url }}', '{{ addslashes($reading->trip_name ?: 'Odometer Reading') }}', '{{ number_format($reading->odometer_km, 1) }} km', '{{ $reading->reading_date?->format('d M Y') ?? '' }} {{ $reading->reading_time ? \Carbon\Carbon::parse($reading->reading_time)->format('h:i A') : '' }}')" class="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-indigo-200 hover:text-white transition cursor-pointer" title="View Odometer Photo in dialog">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                            </svg>
                                        </button>
                                    @endif

                                    <button type="button" onclick='openEditReadingModal(@json($reading))' class="p-1.5 rounded-lg hover:bg-white/20 text-indigo-200 hover:text-white transition cursor-pointer" title="Edit reading">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </button>

                                    <form action="{{ route('odometer.readings.destroy', $reading) }}" method="POST" onsubmit="return confirm('Delete this reading?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg hover:bg-rose-500/20 text-rose-400 hover:text-rose-200 transition" title="Delete reading">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @else
            <!-- No Active Cycle Notice -->
            <div class="p-6 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h2 class="text-base font-bold text-indigo-950 dark:text-indigo-200">Ready to start a new fuel-to-fuel mileage cycle?</h2>
                    <p class="text-xs text-indigo-800 dark:text-indigo-300">
                        Record a <strong>Source Reading</strong> (at refuel or start of week). As you ride daily, add intermediate legs, then close it at your next refuel to get your exact km/L mileage!
                    </p>
                </div>
                <button type="button" onclick="switchToTab('source')" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition whitespace-nowrap cursor-pointer">
                    🟢 Start New Cycle
                </button>
            </div>
        @endif

        <!-- QUICK RECORD CARD WITH TABS (SOURCE / INTERMEDIATE / ENDING) -->
        <div id="quick-record" class="p-6 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm space-y-5 scroll-mt-6">
            <div>
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Record Odometer Reading</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Select the reading type below to log a starting anchor, daily trip leg, or cycle refuel end.
                </p>
            </div>

            <!-- Tab Buttons -->
            <div class="flex items-center gap-1 sm:gap-2 p-1.5 rounded-xl bg-slate-100 dark:bg-slate-900/60 max-sm:flex-wrap max-sm:[&>button]:basis-full border border-slate-200 dark:border-slate-700 text-xs font-semibold">
                <button type="button" onclick="switchToTab('source')" id="tab-btn-source" class="flex-1 py-2 px-3 rounded-lg transition text-slate-700 dark:text-slate-300 cursor-pointer flex items-center justify-center gap-1.5">
                    <span>🟢</span>
                    <span>1. Source (Start Cycle)</span>
                </button>
                <button type="button" onclick="switchToTab('intermediate')" id="tab-btn-intermediate" class="flex-1 py-2 px-3 rounded-lg transition text-slate-700 dark:text-slate-300 cursor-pointer flex items-center justify-center gap-1.5">
                    <span>🟡</span>
                    <span>2. Intermediate (Trip Leg)</span>
                </button>
                <button type="button" onclick="switchToTab('ending')" id="tab-btn-ending" class="flex-1 py-2 px-3 rounded-lg transition text-slate-700 dark:text-slate-300 cursor-pointer flex items-center justify-center gap-1.5">
                    <span>🔴</span>
                    <span>3. Ending (Refuel & Close)</span>
                </button>
            </div>

            <!-- Form -->
            <form action="{{ route('odometer.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4" id="odometer-reading-form">
                @csrf
                <input type="hidden" name="reading_type" id="reading_type" value="{{ $activeGroup ? 'intermediate' : 'source' }}">

                <!-- Common Row: Vehicle, Odometer KM, Date, Time -->
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div>
                        <label for="vehicle_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Vehicle
                        </label>
                        <select name="vehicle_id" id="vehicle_id" onchange="window.refreshOdometerPreview(true)"
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            @foreach($vehicles->filter(fn ($vehicle) => $vehicle->is_active || $vehicle->id === $selectedVehicle?->id) as $vehicle)
                                <option value="{{ $vehicle->id }}" @selected((int) old('vehicle_id', $selectedVehicle?->id) === $vehicle->id)>
                                    {{ $vehicle->typeIcon() }} {{ $vehicle->label() }}{{ $vehicle->model ? ' ('.$vehicle->model.')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="odometer_km" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Odometer Reading (km) <span class="text-rose-500">*</span>
                        </label>
                        <input type="number" step="0.1" name="odometer_km" id="odometer_km" min="0" required oninput="window.refreshOdometerPreview(false)"
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            placeholder="e.g. 38513.6"
                            value="{{ old('odometer_km') }}">
                        <p id="km-helper" class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            Supports scooter decimal values (e.g. 38513.6).
                        </p>
                    </div>

                    <div>
                        <label for="reading_date" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Date <span class="text-rose-500">*</span>
                        </label>
                        <input type="date" name="reading_date" id="reading_date" required
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            value="{{ old('reading_date', now()->toDateString()) }}">
                    </div>

                    <div>
                        <label for="reading_time" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Time
                        </label>
                        <input type="time" name="reading_time" id="reading_time"
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            value="{{ old('reading_time') }}" data-now>
                    </div>
                </div>

                <!-- Live preview: previous reading of this vehicle → this entry -->
                <div id="odometer-preview" class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 text-xs">
                    <div>
                        <span class="block text-[11px] uppercase tracking-wider font-semibold text-indigo-500 dark:text-indigo-300">Previous reading</span>
                        <span id="preview-previous-km" class="block text-base font-bold text-slate-900 dark:text-white">—</span>
                        <span id="preview-previous-meta" class="block text-[11px] text-slate-500 dark:text-slate-400">No readings yet for this vehicle</span>
                    </div>
                    <div>
                        <span class="block text-[11px] uppercase tracking-wider font-semibold text-indigo-500 dark:text-indigo-300">This entry</span>
                        <span id="preview-current-km" class="block text-base font-bold text-slate-900 dark:text-white">—</span>
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">What you are entering now</span>
                    </div>
                    <div>
                        <span class="block text-[11px] uppercase tracking-wider font-semibold text-indigo-500 dark:text-indigo-300">Distance since previous</span>
                        <span id="preview-delta-km" class="block text-base font-bold text-emerald-600 dark:text-emerald-400">—</span>
                        <span id="preview-cycle-meta" class="block text-[11px] text-slate-500 dark:text-slate-400"></span>
                    </div>
                </div>

                <!-- Skipped readings: start a new cycle so the gap is never counted -->
                <input type="hidden" name="cycle_choice" id="cycle_choice" value="{{ old('cycle_choice') }}">
                <div id="skip-question" class="hidden p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200" data-fe-for="cycle_choice" role="group" aria-labelledby="skip-question-title">
                    <p id="skip-question-title" class="text-sm font-bold">Did you skip readings?</p>
                    <p id="skip-question-detail" class="mt-0.5"></p>
                    <div class="mt-2.5 flex flex-wrap gap-2">
                        <button type="button" data-cycle-choice="new" class="px-3.5 py-2 rounded-xl border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-900 font-semibold cursor-pointer aria-pressed:bg-amber-500 aria-pressed:text-white aria-pressed:border-amber-500" aria-pressed="false">Start new cycle</button>
                        <button type="button" data-cycle-choice="continue" class="px-3.5 py-2 rounded-xl border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-900 font-semibold cursor-pointer aria-pressed:bg-amber-500 aria-pressed:text-white aria-pressed:border-amber-500" aria-pressed="false">Continue this cycle</button>
                    </div>
                </div>
                <div id="new-cycle-row" class="hidden">
                <label for="start_new_cycle" class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 dark:border-slate-700 text-xs cursor-pointer">
                    <input type="checkbox" name="start_new_cycle" id="start_new_cycle" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" @checked(old('start_new_cycle'))>
                    <span>
                        <span class="block text-sm font-semibold text-slate-800 dark:text-slate-200">Start a new cycle (skipped readings)</span>
                        <span id="new-cycle-hint" class="block text-slate-500 dark:text-slate-400">This reading starts a new cycle. The km since the last reading stay untracked: never counted in any cycle's mileage or cost.</span>
                    </span>
                </label>
                </div>

                <!-- SOURCE SPECIFIC FIELDS -->
                <div id="fields-source" class="space-y-4 pt-2 border-t border-slate-200 dark:border-slate-700">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="group_title" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Cycle Title (Optional)
                            </label>
                            <input type="text" name="group_title" id="group_title"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. Week of {{ now()->startOfWeek()->format('d M') }} – {{ now()->endOfWeek()->format('d M Y') }}">
                        </div>

                        <div>
                            <label for="start_fuel_entry_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Link Starting Petrol Entry (Optional)
                            </label>
                            <select name="start_fuel_entry_id" id="start_fuel_entry_id"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <option value="">-- Select recent refuel (Optional) --</option>
                                @foreach($recentFuelEntries as $fuel)
                                    <option value="{{ $fuel->id }}" data-vehicle="{{ $fuel->vehicle_id }}">
                                        {{ \Carbon\Carbon::parse($fuel->date)->format('d M') }} · ₹{{ number_format($fuel->amount, 0) }} ({{ $fuel->litres }} L) {{ $fuel->petrol_station ? 'at ' . $fuel->petrol_station : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- INTERMEDIATE / ENDING COMMON TRIP FIELDS (From, To, Trip Name) -->
                <div id="fields-trip" class="space-y-4 pt-2 border-t border-slate-200 dark:border-slate-700">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="trip_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Trip Name / Purpose
                            </label>
                            <input type="text" name="trip_name" id="trip_name"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. Morning College Run, Bakery">
                        </div>

                        <div>
                            <label for="source_location" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                From (Source Location)
                            </label>
                            <input type="text" name="source_location" id="source_location"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. Home, Goldwins">
                        </div>

                        <div>
                            <label for="destination" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                To (Destination)
                            </label>
                            <input type="text" name="destination" id="destination"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. College, Supermarket">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="duration_minutes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Duration (Minutes, Optional)
                            </label>
                            <input type="number" name="duration_minutes" id="duration_minutes" min="1" max="1440"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. 25 (auto-computes avg speed km/h)">
                        </div>
                    </div>
                </div>

                <!-- ENDING SPECIFIC FIELDS (Ending refuel entry / fuel calculation) -->
                <div id="fields-ending" class="space-y-4 pt-2 border-t border-slate-200 dark:border-slate-700">
                    <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200">
                        <strong>Full-Tank Refuel Method:</strong> Linking your ending petrol entry (refill back to full) provides the exact litres consumed to calculate true mileage (km/L).
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-2">
                            <label for="end_fuel_entry_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Link Ending Petrol Refuel Entry
                            </label>
                            <select name="end_fuel_entry_id" id="end_fuel_entry_id"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <option value="">-- Select ending petrol entry --</option>
                                @foreach($recentFuelEntries as $fuel)
                                    <option value="{{ $fuel->id }}" data-vehicle="{{ $fuel->vehicle_id }}">
                                        {{ \Carbon\Carbon::parse($fuel->date)->format('d M') }} · ₹{{ number_format($fuel->amount, 0) }} ({{ $fuel->litres }} L) {{ $fuel->petrol_station ? 'at ' . $fuel->petrol_station : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="manual_litres" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Or Manual Litres
                            </label>
                            <input type="number" step="0.01" name="manual_litres" id="manual_litres"
                                class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                placeholder="e.g. 3.45">
                        </div>
                    </div>
                </div>

                <!-- Optional Image & Notes (Common to all types) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-200 dark:border-slate-700">
                    <div>
                        <label for="odometer_image" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Odometer Photo (Optional · Cloudinary / Supabase)
                        </label>
                        <input type="file" name="odometer_image" id="odometer_image" accept="image/*"
                            onchange="handleImageOptimization(this, 'odometer-image-preview')"
                            class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-950 dark:file:text-indigo-300">
                        <div id="odometer-image-preview" class="hidden"></div>
                        <p class="text-[11px] text-slate-400 mt-1">Saved directly to your Cloudinary `odometer` folder. Auto-optimized for fast mobile upload.</p>
                        <x-attachments-field class="mt-3" />
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Notes / Remarks (Optional)
                        </label>
                        <input type="text" name="notes" id="notes"
                            class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            placeholder="e.g. Heavy traffic on Avinashi road, gentle driving">
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-2 flex justify-end">
                    <button type="submit" id="submit-btn" class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm shadow-sm transition flex items-center gap-2 cursor-pointer">
                        <span id="btn-icon">💾</span>
                        <span id="btn-text">Save Reading</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- READINGS LOG: every entry with the previous reading of the same vehicle -->
        <div id="readings-log" class="p-6 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm space-y-4 scroll-mt-6">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Odometer Log</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Every reading with the previous reading of the same vehicle and the distance covered since.
                    </p>
                </div>
                <form action="{{ route('odometer.index') }}#readings-log" method="GET" class="flex flex-wrap items-center gap-2 text-xs">
                    @if($selectedVehicle)
                        <input type="hidden" name="vehicle_id" value="{{ $selectedVehicle->id }}">
                    @endif
                    <select name="log_vehicle" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                        <option value="">All vehicles</option>
                        @foreach($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" @selected((int) request('log_vehicle') === $vehicle->id)>{{ $vehicle->name }}</option>
                        @endforeach
                    </select>
                    <select name="type" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                        <option value="">All types</option>
                        @foreach(['source' => 'Source', 'intermediate' => 'Trip leg', 'ending' => 'Ending'] as $typeValue => $typeLabel)
                            <option value="{{ $typeValue }}" @selected(request('type') === $typeValue)>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search trip, place, notes"
                        class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer">Filter</button>
                    @if(request()->hasAny(['log_vehicle', 'type', 'search']))
                        <a href="{{ route('odometer.index', array_filter(['vehicle_id' => $selectedVehicle?->id])) }}#readings-log" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold">Reset</a>
                    @endif
                </form>
            </div>

            <div class="overflow-x-auto -mx-6 px-6">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-900/60 text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-3 px-3">Date</th>
                            <th class="py-3 px-3">Vehicle</th>
                            <th class="py-3 px-3">Type</th>
                            <th class="py-3 px-3 text-right">Previous</th>
                            <th class="py-3 px-3 text-right">This Entry</th>
                            <th class="py-3 px-3 text-right">Distance</th>
                            <th class="py-3 px-3">Trip / Route</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($allReadings as $reading)
                            @php
                                $distanceFromPrevious = $reading->distance_from_previous;
                                $editPayload = $reading->only(['id', 'odometer_km', 'reading_date', 'reading_time', 'trip_name', 'source_location', 'destination', 'duration_minutes', 'notes']);
                            @endphp
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-900/40">
                                <td class="py-2.5 px-3 whitespace-nowrap font-mono text-slate-600 dark:text-slate-300">
                                    {{ $reading->reading_date?->format('d M Y') }}
                                    <span class="block text-[10px] text-slate-400">{{ $reading->reading_time ? \Carbon\Carbon::parse($reading->reading_time)->format('h:i A') : '' }}</span>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap text-slate-700 dark:text-slate-200">{{ $reading->vehicle?->name ?? '—' }}</td>
                                <td class="py-2.5 px-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $reading->reading_type === 'source' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : ($reading->reading_type === 'ending' ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300') }}">
                                        {{ $reading->reading_type === 'intermediate' ? 'Leg' : ucfirst($reading->reading_type) }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono whitespace-nowrap text-slate-500 dark:text-slate-400">
                                    @if($reading->previous_odometer_km !== null)
                                        {{ number_format($reading->previous_odometer_km, 1) }} km
                                        <span class="block text-[10px] text-slate-400">{{ \Carbon\Carbon::parse($reading->previous_reading_date)->format('d M') }}</span>
                                    @else
                                        <span class="text-slate-400">First reading</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold whitespace-nowrap text-slate-900 dark:text-white">{{ number_format($reading->odometer_km, 1) }} km</td>
                                <td class="py-2.5 px-3 text-right font-mono whitespace-nowrap">
                                    @if($distanceFromPrevious === null)
                                        <span class="text-slate-400">—</span>
                                    @elseif($distanceFromPrevious < 0)
                                        <span class="font-semibold text-rose-600 dark:text-rose-400" title="Lower than the previous reading — check for a typo">{{ number_format($distanceFromPrevious, 1) }} km ⚠️</span>
                                    @else
                                        <span class="font-semibold text-emerald-600 dark:text-emerald-400">+{{ number_format($distanceFromPrevious, 1) }} km</span>
                                    @endif

                                    @if($reading->group && $reading->reading_type === 'ending')
                                        @if($reading->group->calculated_mileage > 0)
                                            <div class="mt-0.5">
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-700 shadow-xs" title="Cycle mileage: {{ $reading->group->calculated_mileage }} km/L">
                                                    ⚡ {{ number_format($reading->group->calculated_mileage, 1) }} km/L
                                                </span>
                                            </div>
                                        @else
                                            <div class="mt-0.5">
                                                <button type="button"
                                                    onclick="openFuelModalFromButton(this)"
                                                    data-group-id="{{ $reading->group->id }}"
                                                    data-title="{{ $reading->group->title }}"
                                                    data-end-fuel-id="{{ $reading->group->end_fuel_entry_id ?? '' }}"
                                                    data-start-fuel-id="{{ $reading->group->start_fuel_entry_id ?? '' }}"
                                                    data-total-litres="{{ $reading->group->total_litres ?? '' }}"
                                                    data-total-cost="{{ $reading->group->total_fuel_cost ?? '' }}"
                                                    data-notes="{{ $reading->group->notes ?? '' }}"
                                                    data-vehicle-id="{{ $reading->group->vehicle_id ?? '' }}"
                                                    data-total-km="{{ $reading->group->total_km ?? 0 }}"
                                                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300 dark:border-amber-700 hover:bg-amber-200 transition cursor-pointer" title="Add petrol entry to calculate mileage">
                                                    ⛽ Add Petrol
                                                </button>
                                            </div>
                                        @endif
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-slate-600 dark:text-slate-300 max-w-[220px]">
                                    <span class="block truncate font-medium">{{ $reading->trip_name ?: '—' }}</span>
                                    @if($reading->source_location || $reading->destination)
                                        <span class="block truncate text-[10px] text-slate-400">{{ $reading->source_location ?: '—' }} → {{ $reading->destination ?: '—' }}</span>
                                    @endif
                                </td>
                                <td class="act-cell py-2.5 px-3 text-right whitespace-nowrap">
                                    <x-row-actions :title="number_format($reading->odometer_km, 1).' km · '.$reading->reading_date?->format('d M Y')">
                                    @if($reading->group && $reading->reading_type === 'ending')
                                        <button type="button"
                                            onclick="openFuelModalFromButton(this)"
                                            data-group-id="{{ $reading->group->id }}"
                                            data-title="{{ $reading->group->title }}"
                                            data-end-fuel-id="{{ $reading->group->end_fuel_entry_id ?? '' }}"
                                            data-start-fuel-id="{{ $reading->group->start_fuel_entry_id ?? '' }}"
                                            data-total-litres="{{ $reading->group->total_litres ?? '' }}"
                                            data-total-cost="{{ $reading->group->total_fuel_cost ?? '' }}"
                                            data-notes="{{ $reading->group->notes ?? '' }}"
                                            data-vehicle-id="{{ $reading->group->vehicle_id ?? '' }}"
                                            data-total-km="{{ $reading->group->total_km ?? 0 }}"
                                            role="menuitem" class="ra-item"><span>Petrol</span><small>Add or edit the petrol of this cycle</small></button>
                                    @endif
                                    @if($reading->image_url || $reading->attachments->isNotEmpty())
                                        <x-image-gallery-button role="menuitem" class="ra-item text-slate-800! text-sm! font-semibold no-underline!" label="Photo" :urls="$reading->imageUrls()" :title="$reading->trip_name ?: 'Odometer Reading'" :subtitle="number_format($reading->odometer_km, 1).' km · '.$reading->reading_date?->format('d M Y')" />
                                    @endif
                                    <button type="button" onclick='openEditReadingModal(@json($editPayload))' role="menuitem" class="ra-item"><span>Edit</span></button>
                                    <x-action-item :action="route('odometer.readings.destroy', $reading)" method="DELETE" danger :ask="[
                                        'title' => 'Delete this reading?', 'message' => number_format($reading->odometer_km, 1).' km · '.$reading->reading_date?->format('d M Y'), 'field' => 'confirmed',
                                        'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It cannot be brought back.', 'tone' => 'danger']],
                                    ]">Delete</x-action-item>
                                    </x-row-actions>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-8 text-center text-slate-400">No odometer readings found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div>
                {{ $allReadings->fragment('readings-log')->links() }}
            </div>
        </div>

        <!-- COMPLETED CYCLES HISTORY -->
        <div class="p-6 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Completed Mileage Cycles</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Past fuel-to-fuel cycles with calculated distance, fuel consumed, and true km/L efficiency.
                    </p>
                </div>
            </div>

            @if($completedGroups->isEmpty())
                <div class="py-12 text-center text-slate-400">
                    <span class="text-3xl">🛵</span>
                    <p class="text-sm font-medium mt-2">No completed cycles yet.</p>
                    <p class="text-xs text-slate-500 mt-0.5">Start your first cycle above with a Source reading!</p>
                </div>
            @else
                <div class="space-y-3">
                    @foreach($completedGroups as $group)
                        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-300 dark:hover:border-indigo-700 transition flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-bold text-slate-900 dark:text-white text-sm">{{ $group->title }}</h3>
                                    @if($group->calculated_mileage > 0)
                                        @php
                                            $badgeClass = $group->calculated_mileage >= 45 
                                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' 
                                                : ($group->calculated_mileage >= 35 
                                                    ? 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300 border-sky-200 dark:border-sky-800' 
                                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border-amber-200 dark:border-amber-800');
                                        @endphp
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $badgeClass }} flex items-center gap-1 shadow-xs">
                                            <span>⚡</span> {{ number_format($group->calculated_mileage, 1) }} km/L
                                        </span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300 border-amber-300 dark:border-amber-800 flex items-center gap-1">
                                            <span>⚠️</span> Mileage Pending · No Petrol Linked
                                        </span>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                    From {{ number_format($group->start_odometer, 1) }} km &rarr; {{ number_format($group->end_odometer ?? $group->start_odometer, 1) }} km · 
                                    Vehicle: {{ $group->vehicle?->name ?? 'Default' }} · 
                                    {{ $group->created_at->format('d M Y') }}
                                </p>
                            </div>

                            <div class="flex items-center gap-4 sm:gap-6 self-start sm:self-center">
                                <div class="text-right">
                                    <div class="text-base font-bold text-slate-900 dark:text-white">
                                        {{ number_format($group->total_km ?? 0, 1) }} <span class="text-xs font-normal text-slate-500">km</span>
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        {{ $group->total_litres ? number_format($group->total_litres, 2) . ' L' : '— L' }} 
                                        @if($group->cost_per_km > 0)
                                            · ₹{{ number_format($group->cost_per_km, 2) }}/km
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <button type="button"
                                        onclick="openFuelModalFromButton(this)"
                                        data-group-id="{{ $group->id }}"
                                        data-title="{{ $group->title }}"
                                        data-end-fuel-id="{{ $group->end_fuel_entry_id ?? '' }}"
                                        data-start-fuel-id="{{ $group->start_fuel_entry_id ?? '' }}"
                                        data-total-litres="{{ $group->total_litres ?? '' }}"
                                        data-total-cost="{{ $group->total_fuel_cost ?? '' }}"
                                        data-notes="{{ $group->notes ?? '' }}"
                                        data-vehicle-id="{{ $group->vehicle_id ?? '' }}"
                                        data-total-km="{{ $group->total_km ?? 0 }}"
                                        class="px-3 py-1.5 rounded-lg {{ $group->calculated_mileage > 0 ? 'bg-indigo-50 dark:bg-indigo-950 hover:bg-indigo-100 dark:hover:bg-indigo-900 text-indigo-700 dark:text-indigo-300' : 'bg-emerald-600 hover:bg-emerald-700 text-white' }} text-xs font-semibold transition flex items-center gap-1 cursor-pointer">
                                        <span>⛽</span> {{ $group->calculated_mileage > 0 ? 'Edit Petrol' : 'Add Petrol' }}
                                    </button>

                                    <a href="{{ route('odometer.show', $group) }}" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold transition">
                                        View Legs
                                    </a>

                                    <form action="{{ route('odometer.groups.destroy', $group) }}" method="POST" onsubmit="return confirm('Delete this entire cycle and all its readings?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950 text-rose-500 hover:text-rose-700 transition" title="Delete cycle">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="pt-2">
                        {{ $completedGroups->links() }}
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Client-side Tab Switcher Script -->
    <script>
        function switchToTab(type) {
            const readingTypeInput = document.getElementById('reading_type');
            const fieldsSource = document.getElementById('fields-source');
            const fieldsTrip = document.getElementById('fields-trip');
            const fieldsEnding = document.getElementById('fields-ending');
            const btnSource = document.getElementById('tab-btn-source');
            const btnIntermediate = document.getElementById('tab-btn-intermediate');
            const btnEnding = document.getElementById('tab-btn-ending');
            const btnText = document.getElementById('btn-text');
            const kmHelper = document.getElementById('km-helper');

            readingTypeInput.value = type;

            // Reset tab styles
            [btnSource, btnIntermediate, btnEnding].forEach(btn => {
                btn.className = 'flex-1 py-2 px-3 rounded-lg transition text-slate-700 dark:text-slate-300 cursor-pointer flex items-center justify-center gap-1.5 hover:bg-white/50';
            });

            if (type === 'source') {
                btnSource.className = 'flex-1 py-2 px-3 rounded-lg transition bg-white dark:bg-slate-800 text-indigo-700 dark:text-indigo-300 shadow-sm font-bold flex items-center justify-center gap-1.5';
                fieldsSource.classList.remove('hidden');
                fieldsTrip.classList.add('hidden');
                fieldsEnding.classList.add('hidden');
                btnText.textContent = 'Start New Cycle (Source)';
                kmHelper.textContent = 'Enter initial starting odometer reading (e.g. 38509.0).';
            } else if (type === 'intermediate') {
                btnIntermediate.className = 'flex-1 py-2 px-3 rounded-lg transition bg-white dark:bg-slate-800 text-sky-700 dark:text-sky-300 shadow-sm font-bold flex items-center justify-center gap-1.5';
                fieldsSource.classList.add('hidden');
                fieldsTrip.classList.remove('hidden');
                fieldsEnding.classList.add('hidden');
                btnText.textContent = 'Save Trip Leg (Intermediate)';
                kmHelper.textContent = 'Enter current odometer reading to calculate trip leg distance.';
            } else if (type === 'ending') {
                btnEnding.className = 'flex-1 py-2 px-3 rounded-lg transition bg-white dark:bg-slate-800 text-amber-700 dark:text-amber-300 shadow-sm font-bold flex items-center justify-center gap-1.5';
                fieldsSource.classList.add('hidden');
                fieldsTrip.classList.remove('hidden');
                fieldsEnding.classList.remove('hidden');
                btnText.textContent = 'Finish Cycle & Calculate Mileage';
                kmHelper.textContent = 'Enter final odometer reading at refuel point.';
            }

            window.refreshSkipQuestion?.();
        }

        const vehicleSnapshots = @json($vehicleSnapshots);

        // Live "previous reading → this entry" preview for the selected vehicle
        window.refreshOdometerPreview = function (vehicleChanged) {
            const vehicleId = document.getElementById('vehicle_id')?.value;
            const snapshot = vehicleSnapshots[vehicleId] || null;
            const current = parseFloat(document.getElementById('odometer_km').value);
            const fmt = (km) => Number(km).toLocaleString('en-IN', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' km';

            const prevKmEl = document.getElementById('preview-previous-km');
            const prevMetaEl = document.getElementById('preview-previous-meta');
            const currentEl = document.getElementById('preview-current-km');
            const deltaEl = document.getElementById('preview-delta-km');
            const cycleMetaEl = document.getElementById('preview-cycle-meta');

            const hasPrevious = snapshot && snapshot.last_km !== null;
            prevKmEl.textContent = hasPrevious ? fmt(snapshot.last_km) : '—';
            prevMetaEl.textContent = hasPrevious
                ? `${snapshot.name} · ${snapshot.last_date} (${snapshot.last_type === 'intermediate' ? 'leg' : snapshot.last_type})`
                : 'No readings yet for this vehicle';
            currentEl.textContent = isNaN(current) ? '—' : fmt(current);

            if (hasPrevious && !isNaN(current)) {
                const delta = current - snapshot.last_km;
                deltaEl.textContent = (delta >= 0 ? '+' : '') + fmt(delta);
                deltaEl.className = 'block text-base font-bold ' + (delta >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400');
            } else {
                deltaEl.textContent = '—';
                deltaEl.className = 'block text-base font-bold text-emerald-600 dark:text-emerald-400';
            }

            cycleMetaEl.textContent = snapshot?.has_active_cycle
                ? `Active cycle: ${snapshot.active_title}`
                : 'No active cycle — record a Source reading first';
            if (hasPrevious && !isNaN(current) && current < snapshot.last_km) {
                cycleMetaEl.textContent = '⚠️ Lower than the previous reading — check for a typo';
            }

            // Petrol fills of another vehicle cannot be linked to this vehicle's cycle
            ['start_fuel_entry_id', 'end_fuel_entry_id'].forEach((id) => {
                const select = document.getElementById(id);
                select?.querySelectorAll('option[data-vehicle]').forEach((option) => {
                    const other = option.dataset.vehicle !== '' && option.dataset.vehicle !== String(vehicleId);
                    option.hidden = other;
                    option.disabled = other;
                    if (other && option.selected) select.value = '';
                });
            });

            if (vehicleChanged) {
                document.getElementById('cycle_choice').value = '';
                document.getElementById('start_new_cycle').checked = false;
                switchToTab(snapshot?.has_active_cycle ? 'intermediate' : 'source');
            }
            window.refreshSkipQuestion?.();
        };

        // Skipped readings: a leg or ending reading far past the last one asks whether readings were
        // skipped. "Start new cycle" (or the switch) makes it the start of a new cycle, so the gap is
        // never counted in any cycle; "Continue this cycle" keeps it in the current one.
        (function () {
            const form = document.getElementById('odometer-reading-form');
            const question = document.getElementById('skip-question');
            const detail = document.getElementById('skip-question-detail');
            const switchRow = document.getElementById('new-cycle-row');
            const newCycle = document.getElementById('start_new_cycle');
            const choice = document.getElementById('cycle_choice');
            const fmt = (km) => Number(km).toLocaleString('en-IN', { maximumFractionDigits: 1 });
            let askedOnSubmit = false;

            function jump() {
                const snapshot = vehicleSnapshots[document.getElementById('vehicle_id')?.value] || null;
                const current = parseFloat(document.getElementById('odometer_km').value);
                if (!snapshot || snapshot.last_km === null || isNaN(current)) return null;
                return { km: current - snapshot.last_km, last: snapshot.last_km, limit: snapshot.jump_limit };
            }

            window.refreshSkipQuestion = function () {
                const isLeg = document.getElementById('reading_type').value !== 'source';
                switchRow.classList.toggle('hidden', !isLeg);
                const gap = isLeg ? jump() : null;
                const large = !!gap && gap.km > gap.limit;
                question.classList.toggle('hidden', !large);
                if (large) {
                    detail.textContent = `${fmt(gap.km)} km since the last reading (${fmt(gap.last)} km). Start new cycle keeps those ${fmt(gap.km)} km untracked; Continue this cycle counts them in it.`;
                }
                const picked = newCycle.checked ? 'new' : choice.value;
                question.querySelectorAll('[data-cycle-choice]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.cycleChoice === picked)));
            };

            question.addEventListener('click', (event) => {
                const button = event.target.closest('[data-cycle-choice]');
                if (!button) return;
                choice.value = button.dataset.cycleChoice;
                newCycle.checked = choice.value === 'new';
                window.refreshSkipQuestion();
                if (askedOnSubmit) form.requestSubmit(document.getElementById('submit-btn'));
            });

            newCycle.addEventListener('change', () => {
                choice.value = newCycle.checked ? 'new' : (choice.value === 'new' ? '' : choice.value);
                window.refreshSkipQuestion();
            });

            form.feCheck = () => {
                if (question.classList.contains('hidden') || newCycle.checked || choice.value) return [];
                askedOnSubmit = true;
                return [{ control: question, message: 'Pick Start new cycle or Continue this cycle.' }];
            };
        })();

        // Initialize with proper active tab on page load
        document.addEventListener('DOMContentLoaded', () => {
            const hasActive = @json((bool)$activeGroup);
            switchToTab(hasActive ? 'intermediate' : 'source');
            window.refreshOdometerPreview(false);
        });

        function openEditReadingModal(reading) {
            const form = document.getElementById('edit-reading-form');
            form.action = `/odometer/readings/${reading.id}`;

            document.getElementById('edit_odometer_km').value = reading.odometer_km;
            document.getElementById('edit_reading_date').value = reading.reading_date ? reading.reading_date.substring(0, 10) : '';
            document.getElementById('edit_reading_time').value = reading.reading_time ? reading.reading_time.substring(0, 5) : '';
            document.getElementById('edit_trip_name').value = reading.trip_name || '';
            document.getElementById('edit_source_location').value = reading.source_location || '';
            document.getElementById('edit_destination').value = reading.destination || '';
            document.getElementById('edit_duration_minutes').value = reading.duration_minutes || '';
            document.getElementById('edit_notes').value = reading.notes || '';

            document.getElementById('edit-reading-modal').classList.remove('hidden');
        }

        function closeEditReadingModal() {
            document.getElementById('edit-reading-modal').classList.add('hidden');
        }

        async function handleImageOptimization(inputEl, previewContainerId) {
            const file = inputEl.files && inputEl.files[0];
            if (!file || !file.type.startsWith('image/')) return;

            const previewEl = document.getElementById(previewContainerId);
            if (previewEl) {
                previewEl.innerHTML = `
                    <div class="flex items-center gap-2 mt-2 p-2 rounded-xl bg-indigo-50 dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">
                        <span class="animate-spin inline-block">⏳</span>
                        <span>Optimizing photo for fast mobile upload (${(file.size / (1024 * 1024)).toFixed(1)} MB)...</span>
                    </div>
                `;
                previewEl.classList.remove('hidden');
            }

            try {
                if (file.size > 800 * 1024) {
                    const compressedBlob = await compressImageFile(file, 1920, 0.82);
                    if (compressedBlob && compressedBlob.size < file.size) {
                        const dt = new DataTransfer();
                        const optimizedFile = new File([compressedBlob], file.name.replace(/\.[^/.]+$/, ".jpg"), {
                            type: 'image/jpeg',
                            lastModified: Date.now()
                        });
                        dt.items.add(optimizedFile);
                        inputEl.files = dt.files;

                        if (previewEl) {
                            const origMB = (file.size / (1024 * 1024)).toFixed(1);
                            const newKB = Math.round(compressedBlob.size / 1024);
                            const thumbUrl = URL.createObjectURL(compressedBlob);
                            previewEl.innerHTML = `
                                <div class="flex items-center gap-2.5 mt-2 p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs">
                                    <img src="${thumbUrl}" class="w-9 h-9 rounded-lg object-cover border border-emerald-300 dark:border-emerald-700">
                                    <div class="flex-1 min-w-0">
                                        <p class="font-semibold text-emerald-800 dark:text-emerald-200 truncate">${optimizedFile.name}</p>
                                        <p class="text-[11px] text-emerald-600 dark:text-emerald-400">⚡ Mobile-optimized: ${origMB}MB → ${newKB}KB</p>
                                    </div>
                                    <button type="button" onclick="clearImageUpload('${inputEl.id}', '${previewContainerId}')" class="text-slate-400 hover:text-rose-500 font-bold px-1.5 cursor-pointer">&times;</button>
                                </div>
                            `;
                        }
                        return;
                    }
                }

                if (previewEl) {
                    const thumbUrl = URL.createObjectURL(file);
                    const sizeKB = Math.round(file.size / 1024);
                    previewEl.innerHTML = `
                        <div class="flex items-center gap-2.5 mt-2 p-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs">
                            <img src="${thumbUrl}" class="w-9 h-9 rounded-lg object-cover border border-slate-300 dark:border-slate-600">
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-slate-800 dark:text-slate-200 truncate">${file.name}</p>
                                <p class="text-[11px] text-slate-500">${sizeKB} KB ready</p>
                            </div>
                            <button type="button" onclick="clearImageUpload('${inputEl.id}', '${previewContainerId}')" class="text-slate-400 hover:text-rose-500 font-bold px-1.5 cursor-pointer">&times;</button>
                        </div>
                    `;
                }
            } catch (err) {
                console.warn('Client-side compression skipped:', err);
            }
        }

        function clearImageUpload(inputId, previewContainerId) {
            const input = document.getElementById(inputId);
            const preview = document.getElementById(previewContainerId);
            if (input) input.value = '';
            if (preview) {
                preview.innerHTML = '';
                preview.classList.add('hidden');
            }
        }

        function compressImageFile(file, maxDimension = 1920, quality = 0.82) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onerror = reject;
                reader.onload = (e) => {
                    const img = new Image();
                    img.onerror = reject;
                    img.onload = () => {
                        let width = img.width;
                        let height = img.height;

                        if (width > maxDimension || height > maxDimension) {
                            if (width > height) {
                                height = Math.round((height * maxDimension) / width);
                                width = maxDimension;
                            } else {
                                width = Math.round((width * maxDimension) / height);
                                height = maxDimension;
                            }
                        }

                        const canvas = document.createElement('canvas');
                        canvas.width = width;
                        canvas.height = height;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, width, height);

                        canvas.toBlob((blob) => {
                            resolve(blob);
                        }, 'image/jpeg', quality);
                    };
                    img.src = e.target.result;
                };
                reader.readAsDataURL(file);
            });
        }

        function openPhotoModal(url, tripName, km, dateStr) {
            if (window.openImageModal) {
                window.openImageModal(url, (tripName ? tripName + ' · ' : '') + km, dateStr || 'Odometer photo');
                return;
            }
            const modal = document.getElementById('photo-dialog-modal');
            const img = document.getElementById('photo-modal-img');
            const title = document.getElementById('photo-modal-title');
            const sub = document.getElementById('photo-modal-subtitle');
            const ext = document.getElementById('photo-modal-external');

            if (!modal || !img) return;
            img.src = url;
            if (ext) ext.href = url;
            if (title) title.textContent = (tripName ? tripName + ' · ' : '') + km;
            if (sub) sub.textContent = dateStr || 'Odometer photo';

            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closePhotoModal() {
            if (window.closeImageModal) window.closeImageModal();
            const modal = document.getElementById('photo-dialog-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closePhotoModal();
                closeEditReadingModal();
            }
        });
    </script>

    <!-- DIALOG MODAL: EDIT ODOMETER READING -->
    <div id="edit-reading-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto" onclick="if(event.target === this) closeEditReadingModal()">
        <div class="relative w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-100 dark:border-slate-800 overflow-hidden my-8" onclick="event.stopPropagation()">
            <div class="p-5 sm:p-6 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span>✏️</span>
                        <span>Edit Odometer Reading</span>
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Update reading details. Leg distances will recalculate automatically.
                    </p>
                </div>
                <button type="button" onclick="closeEditReadingModal()" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-500 hover:text-slate-900 dark:hover:text-white flex items-center justify-center text-lg leading-none transition">
                    &times;
                </button>
            </div>

            <form id="edit-reading-form" action="" method="POST" enctype="multipart/form-data" class="p-5 sm:p-6 space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label for="edit_odometer_km" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Odometer (km) <span class="text-rose-500">*</span>
                        </label>
                        <input type="number" step="0.1" name="odometer_km" id="edit_odometer_km" min="0" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="edit_reading_date" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Date <span class="text-rose-500">*</span>
                        </label>
                        <input type="date" name="reading_date" id="edit_reading_date" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="edit_reading_time" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Time
                        </label>
                        <input type="time" name="reading_time" id="edit_reading_time"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label for="edit_trip_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Trip Name / Purpose
                        </label>
                        <input type="text" name="trip_name" id="edit_trip_name"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="edit_source_location" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            From (Location)
                        </label>
                        <input type="text" name="source_location" id="edit_source_location"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="edit_destination" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            To (Destination)
                        </label>
                        <input type="text" name="destination" id="edit_destination"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="edit_duration_minutes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Duration (Minutes)
                        </label>
                        <input type="number" name="duration_minutes" id="edit_duration_minutes" min="1" max="1440"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label for="edit_odometer_image" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Replace Photo (Optional)
                        </label>
                        <input type="file" name="odometer_image" id="edit_odometer_image" accept="image/*"
                            onchange="handleImageOptimization(this, 'edit-odometer-image-preview')"
                            class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-950 dark:file:text-indigo-300">
                        <div id="edit-odometer-image-preview" class="hidden"></div>
                        <x-attachments-field class="mt-3" label="Add more photos (optional)" />
                    </div>
                </div>

                <div>
                    <label for="edit_notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Notes
                    </label>
                    <input type="text" name="notes" id="edit_notes"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2.5">
                    <button type="button" onclick="closeEditReadingModal()"
                        class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-md shadow-indigo-600/20 transition cursor-pointer">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- PHOTO DIALOG MODAL -->
    <div id="photo-dialog-modal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-md flex items-center justify-center p-3 sm:p-6" onclick="if(event.target === this) closePhotoModal()">
        <div class="relative max-w-3xl w-full max-h-[90vh] bg-slate-900 border border-slate-700/60 rounded-3xl shadow-2xl flex flex-col overflow-hidden" onclick="event.stopPropagation()">
            <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between bg-slate-900/90">
                <div class="min-w-0 pr-4">
                    <h4 id="photo-modal-title" class="text-sm font-bold text-white truncate">Odometer Photo</h4>
                    <p id="photo-modal-subtitle" class="text-xs text-slate-400 truncate"></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a id="photo-modal-external" href="#" target="_blank" class="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-medium transition flex items-center gap-1.5" title="Open full original">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                        </svg>
                        <span class="hidden sm:inline">Open Original</span>
                    </a>
                    <button type="button" onclick="closePhotoModal()" class="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition cursor-pointer" title="Close">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="p-3 sm:p-4 bg-black/60 flex items-center justify-center overflow-auto max-h-[calc(90vh-80px)]">
                <img id="photo-modal-img" src="" alt="Odometer Reading" class="max-w-full max-h-[75vh] w-auto h-auto object-contain rounded-xl shadow-lg border border-slate-800">
            </div>
        </div>
    </div>

    @include('odometer._fuel_modal')
</x-app-layout>
