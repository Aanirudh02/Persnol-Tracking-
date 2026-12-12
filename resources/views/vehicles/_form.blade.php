{{-- Add / Edit vehicle, in the expense form's style (.xf). Keyboard-first through the shared simple-form
     helper (resources/js/app.js, data-xf-keys): Enter moves to the next field and never saves; Ctrl+Enter saves.
     Type is a chip strip (1–3, ← →); Default vehicle is a switch row. --}}
@php
    /** @var \App\Models\Vehicle $vehicle */
    $isEdit = $vehicle->exists;
    $value = fn (string $field, mixed $default = null): mixed => old($field, $vehicle->{$field} ?? $default);
    $type = $value('vehicle_type', 'scooty');
    $isDefault = (bool) old('is_default', $vehicle->is_default);
@endphp

<form id="vehicle-form" action="{{ $isEdit ? route('vehicles.update', $vehicle) : route('vehicles.store') }}" method="POST" autocomplete="off" novalidate class="xf" data-xf-keys>
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif
    <input type="hidden" name="vehicle_type" value="{{ $type }}">
    <input type="hidden" name="is_default" value="{{ $isDefault ? '1' : '0' }}">

    {{-- Name and type --}}
    <div class="xf-sec">
        <div class="xf-grid xf-cp">
            <div class="xf-f">
                <div class="xf-l">Name <span class="xf-k">Enter → next</span></div>
                <input name="name" class="xf-inp" type="text" maxlength="100" required value="{{ $value('name') }}" placeholder="e.g. TVS Pep+" @unless($isEdit) autofocus @endunless>
            </div>
            <div class="xf-f">
                <div class="xf-l">Type <span class="xf-k">1–3 or ← →</span></div>
                <div class="xf-chips" data-pick-for="vehicle_type" data-fe-for="vehicle_type" tabindex="0" data-nav aria-label="Type">
                    @foreach(\App\Models\Vehicle::TYPES as $key => $item)
                        <button type="button" tabindex="-1" class="xf-kc" data-pick="{{ $key }}"><kbd>{{ $loop->iteration }}</kbd>{{ $item['icon'] }} {{ $item['label'] }}</button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Make, model, year, registration --}}
    <div class="xf-sec">
        <div class="xf-grid xf-g3">
            <div class="xf-f"><div class="xf-l">Make <span class="xf-opt">optional</span></div><input name="make" class="xf-inp" type="text" maxlength="100" value="{{ $value('make') }}" placeholder="e.g. TVS"></div>
            <div class="xf-f"><div class="xf-l">Model <span class="xf-opt">optional</span></div><input name="model" class="xf-inp" type="text" maxlength="100" value="{{ $value('model') }}" placeholder="e.g. Pep+"></div>
            <div class="xf-f"><div class="xf-l">Year <span class="xf-opt">optional</span></div><input name="year" class="xf-inp" type="number" min="1980" max="2100" step="1" value="{{ $value('year') }}" placeholder="e.g. 2006"></div>
            <div class="xf-f"><div class="xf-l">Reg no <span class="xf-opt">optional</span></div><input name="registration_number" class="xf-inp" type="text" maxlength="50" value="{{ $value('registration_number') }}" placeholder="e.g. TN01AB1234"></div>
            <div class="xf-f"><div class="xf-l">Fuel</div><input name="fuel_type" class="xf-inp" type="text" maxlength="50" value="{{ $value('fuel_type', 'Petrol') }}" placeholder="Petrol"></div>
            <div class="xf-f"><div class="xf-l">Odometer at start <span class="xf-opt">optional</span></div><input name="odometer_start" class="xf-inp" type="number" min="0" step="1" value="{{ $value('odometer_start') }}" placeholder="km"></div>
        </div>
    </div>

    {{-- Mileage and fuel tank --}}
    <div class="xf-sec">
        <div class="xf-grid xf-g3">
            <div class="xf-f"><div class="xf-l">Mileage (km/L)</div><input name="default_mileage_kmpl" class="xf-inp" type="number" min="1" max="200" step="0.1" required value="{{ $value('default_mileage_kmpl', 40) }}" placeholder="e.g. 40"></div>
            <div class="xf-f"><div class="xf-l">Tank (litres) <span class="xf-opt">optional</span></div><input name="tank_capacity_litres" class="xf-inp" type="number" min="0" step="0.1" value="{{ $value('tank_capacity_litres') }}" placeholder="e.g. 5"></div>
            <div class="xf-f"><div class="xf-l">Purchase date <span class="xf-opt">optional</span></div><input name="purchase_date" class="xf-inp" type="date" value="{{ old('purchase_date', $vehicle->purchase_date?->toDateString()) }}"></div>
            <div class="xf-f"><div class="xf-l">Purchase price ₹ <span class="xf-opt">optional</span></div><input name="purchase_price" class="xf-inp" type="number" min="0" step="0.01" value="{{ $value('purchase_price') }}" placeholder="0.00"></div>
        </div>
        @if($isEdit && $vehicle->actual_mileage_kmpl)
            <p class="xf-hint">Measured from your fuel fills: <b>{{ $vehicle->actual_mileage_kmpl }} km/L</b>. That figure is used where it exists.</p>
        @endif
    </div>

    {{-- Default and notes --}}
    <div class="xf-sec">
        <div class="xf-opts">
            <div class="xf-row" data-switch="is_default">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="Default vehicle"><span class="xf-ic"><x-nav-icon name="fuel" /></span><b>Default vehicle</b><span class="xf-s">picked first for fuel and readings</span><span class="xf-sw"></span></button>
            </div>
        </div>
        <div class="xf-f mt-4"><div class="xf-l">Notes <span class="xf-opt">optional</span></div><textarea name="notes" rows="2" class="xf-inp" placeholder="Service details, insurance…">{{ $value('notes') }}</textarea></div>
    </div>

    <div class="xf-save">
        <span class="xf-keys"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> save · <kbd>Enter</kbd> next field</span>
        <a href="{{ $isEdit ? route('vehicles.show', $vehicle) : route('vehicles.index') }}" class="xf-btn big" data-xf-cancel>Cancel</a>
        <button type="submit" class="xf-btn pri" data-xf-save>{{ $isEdit ? 'Update vehicle' : 'Save vehicle' }}</button>
        <div class="xf-msg" role="alert"></div>
    </div>
</form>
