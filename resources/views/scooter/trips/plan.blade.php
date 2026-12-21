<x-app-layout title="Log Trip">
    @push('head')
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    @endpush

    <div class="max-w-2xl mx-auto space-y-6">
        <div>
            <a href="{{ route('scooter.index') }}" class="text-sm font-semibold text-slate-600 hover:underline">&larr; Back to trips</a>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 mt-2">Log trip</h1>
            <p class="text-sm text-slate-500">Pick the vehicle, then type a place name and pick a suggestion. Add stops if you went via somewhere. Your <a href="{{ route('scooter.places.index') }}" class="font-semibold text-slate-700 underline">saved places</a> show first.</p>
        </div>

        <form action="{{ route('scooter.plan.store') }}" method="POST" class="bg-white p-6 rounded-3xl border border-slate-200 shadow-sm space-y-4 text-sm" id="trip-plan-form">
            @csrf
            {{-- Hidden stops JSON --}}
            <input type="hidden" name="stops" id="stops_json" value="[]">

            {{-- Vehicle first: mileage and fuel price for the estimate come from it --}}
            <div>
                <label for="vehicle_id" class="block font-semibold text-slate-700 mb-1">Vehicle</label>
                <select name="vehicle_id" id="vehicle_id" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                    @foreach($vehicles as $v)
                        @php $facts = $vehicleFacts[$v->id]; @endphp
                        <option
                            value="{{ $v->id }}"
                            data-mileage="{{ $facts['mileage'] }}"
                            data-price="{{ $facts['price'] }}"
                            data-odometer="{{ $facts['odometer'] !== null ? number_format($facts['odometer']) : '' }}"
                            data-title="{{ $facts['title'] }}"
                            @selected((int) old('vehicle_id', $defaultVehicle?->id) === $v->id)
                        >{{ $v->typeIcon() }} {{ $v->label() }} &mdash; {{ $facts['mileage'] }} km/L</option>
                    @endforeach
                </select>
                <p id="vehicle-facts" class="mt-1 text-xs text-slate-500"></p>
                @if($vehicles->isEmpty())
                    <p class="mt-1 text-xs text-slate-500">No active vehicle. <a href="{{ route('vehicles.create') }}" class="font-semibold text-slate-700 underline">Add a vehicle</a> to estimate petrol.</p>
                @endif
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Title</label>
                <input type="text" name="title" id="trip_title" value="{{ old('title', $defaultVehicle?->rideTitle() ?? 'Scooter Ride') }}" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
            </div>

            {{-- Start --}}
            <div class="relative">
                <label class="block font-semibold text-slate-700 mb-1">Start location *</label>
                <input type="text" id="from_label" name="from_label" required autocomplete="off"
                    placeholder="A saved place, or a street and town"
                    class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl"
                    value="{{ old('from_label') }}">
                <input type="hidden" name="start_latitude"  id="start_latitude"  value="{{ old('start_latitude') }}">
                <input type="hidden" name="start_longitude" id="start_longitude" value="{{ old('start_longitude') }}">
                <input type="hidden" name="start_address"   id="start_address"   value="{{ old('start_address') }}">
                <p id="from_picked" class="mt-1 text-xs text-slate-500 hidden"></p>
                <a id="from_maps" href="#" target="_blank" class="hidden text-xs font-semibold text-slate-700 hover:underline">View start on Google Maps</a>
                <div id="from_suggest" class="geo-suggest hidden"></div>
            </div>

            {{-- Stops container --}}
            <div id="stops-container" class="space-y-3"></div>

            {{-- Add stop button --}}
            <button type="button"
                onclick="window.addStopRow()"
                class="flex items-center gap-2 text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 px-3 py-2 rounded-xl transition">
                &#xFF0B; Add stop (via)
            </button>

            {{-- End --}}
            <div class="relative">
                <label class="block font-semibold text-slate-700 mb-1">End location *</label>
                <input type="text" id="to_label" name="to_label" required autocomplete="off"
                    placeholder="A saved place, or a street and town"
                    class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl"
                    value="{{ old('to_label') }}">
                <input type="hidden" name="end_latitude"  id="end_latitude"  value="{{ old('end_latitude') }}">
                <input type="hidden" name="end_longitude" id="end_longitude" value="{{ old('end_longitude') }}">
                <input type="hidden" name="end_address"   id="end_address"   value="{{ old('end_address') }}">
                <p id="to_picked" class="mt-1 text-xs text-slate-500 hidden"></p>
                <a id="to_maps" href="#" target="_blank" class="hidden text-xs font-semibold text-slate-700 hover:underline">View end on Google Maps</a>
                <div id="to_suggest" class="geo-suggest hidden"></div>
            </div>

            {{-- Map preview --}}
            <div>
                <div id="trip-map-preview" class="w-full"></div>
                <p class="mt-1 text-xs text-slate-400">&#x1F5FA; Live route preview — powered by OpenStreetMap</p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                <div class="col-span-2 sm:col-span-1">
                    <label class="block font-semibold text-slate-700 mb-1">Date</label>
                    <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label for="start_time" class="block font-semibold text-slate-700 mb-1">Start time *</label>
                    <input type="time" name="start_time" id="start_time" required value="{{ old('start_time') }}" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label for="end_time" class="block font-semibold text-slate-700 mb-1">End time *</label>
                    <input type="time" name="end_time" id="end_time" required value="{{ old('end_time') }}" data-now class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
            </div>

            <label class="flex items-center gap-2 font-semibold text-slate-700">
                <input type="checkbox" name="to_and_fro" id="to_and_fro" value="1" checked class="rounded border-slate-300">
                To and fro (double distance &amp; petrol)
            </label>

            <div id="route-preview" class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-sm space-y-1.5">
                <p class="font-semibold text-slate-800">Distance &amp; petrol</p>
                <p>Mileage: <strong id="preview-mileage">{{ number_format($defaultVehicle?->effectiveMileage() ?? 40, 1) }}</strong> km/L</p>
                <p>One way: <strong id="preview-one-way">&mdash;</strong> km</p>
                <p>Trip distance: <strong id="preview-total">&mdash;</strong> km</p>
                <p>Est. petrol used: <strong id="preview-litres">&mdash;</strong> L</p>
                <p>Est. petrol cost: <strong id="preview-cost">&mdash;</strong></p>
                <a id="dir_maps" href="#" target="_blank" class="hidden inline-block pt-1 text-xs font-semibold text-blue-600 hover:underline">&#x1F5FA; Open route in Google Maps &nearr;</a>
                <p id="preview-hint" class="text-xs text-slate-400">Suggestions appear as you type. Tip: shorter names work better (e.g. Chinniyampalayam Coimbatore).</p>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Notes</label>
                <textarea name="notes" rows="2" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">{{ old('notes') }}</textarea>
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold">Save completed trip</button>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const vehicleSelect = document.getElementById('vehicle_id');
            const getMileage = () => parseFloat(vehicleSelect?.selectedOptions?.[0]?.dataset?.mileage || '40');
            const refresh = () => window.previewTripRoute(getMileage());

            // Show the chosen vehicle's last odometer and fuel price; a title still on its
            // automatic value ("Scooty ride") follows the vehicle
            const titleInput = document.getElementById('trip_title');
            const factsLine = document.getElementById('vehicle-facts');
            let autoTitle = vehicleSelect?.selectedOptions?.[0]?.dataset?.title || '';
            const showVehicleFacts = () => {
                const data = vehicleSelect?.selectedOptions?.[0]?.dataset;
                if (!data || !factsLine) return;
                const parts = [];
                parts.push(data.odometer ? `Last odometer ${data.odometer} km` : 'No odometer reading yet');
                parts.push(data.price ? `Fuel ₹${Number(data.price).toFixed(2)}/L` : 'No fuel price yet');
                factsLine.textContent = parts.join(' · ');
                if (titleInput && (titleInput.value.trim() === '' || titleInput.value === autoTitle || titleInput.value === 'Scooter Ride')) {
                    titleInput.value = data.title || titleInput.value;
                }
                autoTitle = data.title || autoTitle;
            };
            showVehicleFacts();

            window.bindPlaceAutocomplete('from_label', 'from_suggest', {
                lat: 'start_latitude', lng: 'start_longitude', address: 'start_address',
                picked: 'from_picked', maps: 'from_maps'
            }, refresh);
            window.bindPlaceAutocomplete('to_label', 'to_suggest', {
                lat: 'end_latitude', lng: 'end_longitude', address: 'end_address',
                picked: 'to_picked', maps: 'to_maps'
            }, refresh);

            vehicleSelect?.addEventListener('change', () => { showVehicleFacts(); refresh(); });
            document.getElementById('to_and_fro')?.addEventListener('change', refresh);

            // Restore stops from old() on validation error
            @if(old('stops'))
                try {
                    const savedStops = JSON.parse(@json(old('stops')));
                    if (Array.isArray(savedStops)) {
                        savedStops.forEach(s => window.addStopRow(s.label || '', s.lat || '', s.lng || ''));
                    }
                } catch(e) {}
            @endif

            // Resolve places before submit if user typed but didn't click a suggestion
            document.getElementById('trip-plan-form')?.addEventListener('submit', async (e) => {
                e.preventDefault();
                const form = e.target;
                const resolve = async (inputId, latId, lngId, addressId) => {
                    const latEl = document.getElementById(latId);
                    if (latEl?.value) return true;
                    const q = document.getElementById(inputId)?.value?.trim() || '';
                    if (q.length < 3) return false;
                    try {
                        const res  = await fetch(`/geo/search?q=${encodeURIComponent(q)}`);
                        const data = await res.json();
                        if (!Array.isArray(data) || !data[0]) return false;
                        document.getElementById(inputId).value   = data[0].label;
                        latEl.value                              = data[0].lat;
                        document.getElementById(lngId).value    = data[0].lng;
                        document.getElementById(addressId).value = data[0].label;
                        return true;
                    } catch (err) { return false; }
                };
                await resolve('from_label', 'start_latitude', 'start_longitude', 'start_address');
                await resolve('to_label',   'end_latitude',   'end_longitude',   'end_address');
                await window.resolveUnpickedStops();
                form.submit();
            });

            refresh();
        });
    </script>
</x-app-layout>

