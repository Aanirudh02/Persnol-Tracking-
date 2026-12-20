@props([
    'vehicles',
    'route',
    'selectedType' => null,
    'selectedVehicleId' => null,
    'allowAll' => true,
    'query' => [],
])

{{--
    Two rows of tabs: vehicle type (All / Scooty / Bike / Car), then each vehicle of that type
    with its registration number. With allowAll off (odometer) a type tab opens its first vehicle,
    and a type with no vehicle yet opens Add vehicle for that type.
--}}
@php
    $vehiclesOfType = $selectedType ? $vehicles->where('vehicle_type', $selectedType) : $vehicles;
    $tabClass = fn (bool $isOn): string => 'shrink-0 px-3.5 py-2 rounded-xl text-xs font-semibold border transition '.($isOn
        ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm'
        : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700');
    $firstVehicleOf = fn (string $type) => $vehicles->where('vehicle_type', $type)->sortByDesc('is_active')->first();
@endphp

<div class="space-y-2">
    <div data-tabs class="flex items-center gap-2 overflow-x-auto pb-1">
        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider shrink-0 w-14">Type</span>
        @if($allowAll)
            <a href="{{ route($route, $query) }}" class="{{ $tabClass(! $selectedType) }}">All</a>
        @endif
        @foreach(\App\Models\Vehicle::TYPES as $typeKey => $type)
            @php $count = $vehicles->where('vehicle_type', $typeKey)->count(); @endphp
            @if($allowAll || $count > 0)
                <a href="{{ route($route, array_merge($query, ['vehicle_type' => $typeKey], $allowAll ? [] : ['vehicle_id' => $firstVehicleOf($typeKey)?->id])) }}"
                    @if($selectedType === $typeKey) aria-current="page" @endif class="{{ $tabClass($selectedType === $typeKey) }}" data-type-tab="{{ $typeKey }}">
                    {{ $type['icon'] }} {{ $type['label'] }} <span class="opacity-70">({{ $count }})</span>
                </a>
            @else
                {{-- No vehicle of this type yet: the tab adds one --}}
                <a href="{{ route('vehicles.create', ['vehicle_type' => $typeKey]) }}" class="{{ $tabClass(false) }}" data-type-tab="{{ $typeKey }}" title="Add a {{ strtolower($type['label']) }}">
                    {{ $type['icon'] }} {{ $type['label'] }} <span class="opacity-70">(0)</span>
                </a>
            @endif
        @endforeach
    </div>

    @if($vehiclesOfType->isNotEmpty())
        <div data-tabs class="flex items-center gap-2 overflow-x-auto pb-1">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider shrink-0 w-14">Vehicle</span>
            @if($allowAll)
                <a href="{{ route($route, array_merge($query, array_filter(['vehicle_type' => $selectedType]))) }}" class="{{ $tabClass(! $selectedVehicleId) }}">
                    All {{ $selectedType ? (\App\Models\Vehicle::TYPES[$selectedType]['label'] ?? '') : '' }}
                </a>
            @endif
            @foreach($vehiclesOfType as $vehicle)
                <a href="{{ route($route, array_merge($query, array_filter(['vehicle_type' => $selectedType, 'vehicle_id' => $vehicle->id]))) }}"
                    @if((int) $selectedVehicleId === $vehicle->id) aria-current="page" @endif class="{{ $tabClass((int) $selectedVehicleId === $vehicle->id) }} {{ $vehicle->is_active ? '' : 'opacity-60' }}"
                    title="{{ $vehicle->is_active ? '' : 'Inactive vehicle' }}">
                    {{ $vehicle->typeIcon() }} {{ $vehicle->name }}
                    @if($vehicle->registration_number)
                        <span class="ml-1 font-mono opacity-75">{{ $vehicle->registration_number }}</span>
                    @endif
                    @unless($vehicle->is_active)
                        <span class="ml-1 opacity-75">(inactive)</span>
                    @endunless
                </a>
            @endforeach
        </div>
    @endif
</div>
