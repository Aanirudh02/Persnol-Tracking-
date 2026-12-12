<x-app-layout title="Vehicles">
    @php $types = \App\Models\Vehicle::TYPES; @endphp
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Vehicles</h1>
                <p class="text-sm text-slate-500">Open a vehicle for its fuel fills, odometer cycles and mileage. An inactive vehicle is hidden from new entries; its history stays.</p>
            </div>
            <a href="{{ route('vehicles.create', array_filter(['vehicle_type' => $selectedType])) }}" class="xf-btn pri" data-vehicle-add>+ Add {{ $selectedType ? strtolower($types[$selectedType]['label']) : 'vehicle' }}</a>
        </div>

        <x-vehicle-tabs :vehicles="$vehicles" route="vehicles.index" :selected-type="$selectedType" :selected-vehicle-id="$selectedVehicleId" />

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" data-vehicle-list>
            @forelse($shown as $vehicle)
                @php
                    $details = collect([$vehicle->make, $vehicle->model, $vehicle->year])->filter()->implode(' · ');
                    $odometer = $lastOdometer[$vehicle->id] ?? null;
                @endphp
                <a href="{{ route('vehicles.show', $vehicle) }}" data-vehicle-row
                   class="flex items-center gap-3 border-t border-slate-100 px-4 py-3.5 first:border-t-0 hover:bg-slate-50 sm:px-5 {{ $vehicle->is_active ? '' : 'opacity-70' }}">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-xl" aria-hidden="true">{{ $vehicle->typeIcon() }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-1.5">
                            <b class="truncate text-[15px] text-slate-900">{{ $vehicle->name }}</b>
                            @if($vehicle->is_default)<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">Default</span>@endif
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $vehicle->is_active ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700' }}">{{ $vehicle->is_active ? 'Active' : 'Inactive' }}</span>
                        </span>
                        <span class="mt-0.5 block truncate text-xs text-slate-500">{{ $details !== '' ? $details : \App\Models\Vehicle::TYPES[$vehicle->vehicle_type]['label'] ?? 'Vehicle' }}</span>
                        <span class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-slate-600">
                            <span><b class="text-slate-900">{{ rtrim(rtrim(number_format($vehicle->effectiveMileage(), 1), '0'), '.') }}</b> km/L{{ $vehicle->actual_mileage_kmpl ? ' measured' : '' }}</span>
                            <span>Last odometer <b class="text-slate-900">{{ $odometer !== null ? number_format($odometer).' km' : '—' }}</b></span>
                        </span>
                    </span>
                    <span class="shrink-0 text-lg text-slate-300" aria-hidden="true">›</span>
                </a>
            @empty
                <div class="px-5 py-10 text-center text-sm text-slate-500" data-vehicle-empty>
                    @if($selectedType)
                        No {{ strtolower($types[$selectedType]['label']) }} yet. <a href="{{ route('vehicles.create', ['vehicle_type' => $selectedType]) }}" class="font-semibold text-slate-900 underline">Add a {{ strtolower($types[$selectedType]['label']) }}</a>.
                    @else
                        No vehicles yet. <a href="{{ route('vehicles.create') }}" class="font-semibold text-slate-900 underline">Add your first vehicle</a>.
                    @endif
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
