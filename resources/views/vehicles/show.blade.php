<x-app-layout title="{{ $vehicle->name }}">
    @php
        $kmpl = fn (?float $value): string => $value === null ? '—' : rtrim(rtrim(number_format($value, 2), '0'), '.').' km/L';
        $details = [
            'Type' => (\App\Models\Vehicle::TYPES[$vehicle->vehicle_type]['icon'] ?? '').' '.(\App\Models\Vehicle::TYPES[$vehicle->vehicle_type]['label'] ?? 'Vehicle'),
            'Make' => $vehicle->make,
            'Model' => $vehicle->model,
            'Year' => $vehicle->year,
            'Reg no' => $vehicle->registration_number,
            'Fuel' => $vehicle->fuel_type,
            'Mileage (set)' => $kmpl($vehicle->default_mileage_kmpl),
            'Mileage (measured)' => $vehicle->actual_mileage_kmpl ? $kmpl($vehicle->actual_mileage_kmpl) : null,
            'Tank' => $vehicle->tank_capacity_litres ? rtrim(rtrim(number_format($vehicle->tank_capacity_litres, 1), '0'), '.').' L' : null,
            'Odometer at start' => $vehicle->odometer_start ? number_format($vehicle->odometer_start).' km' : null,
            'Purchased' => $vehicle->purchase_date?->format('d M Y'),
            'Purchase price' => $vehicle->purchase_price ? '₹'.number_format((float) $vehicle->purchase_price, 2) : null,
        ];
        $tabQuery = ['vehicle_type' => $vehicle->vehicle_type, 'vehicle_id' => $vehicle->id];
    @endphp
    <div class="mx-auto max-w-4xl space-y-4">
        <x-form-header :back="route('vehicles.index')" back-label="Back to Vehicles" :title="$vehicle->typeIcon().' '.$vehicle->name">
            <div class="flex flex-wrap items-center gap-2">
                <form action="{{ route('vehicles.toggle-active', $vehicle) }}" method="POST">
                    @csrf
                    <button type="submit" class="xf-btn big">{{ $vehicle->is_active ? 'Make inactive' : 'Make active' }}</button>
                </form>
                <a href="{{ route('vehicles.edit', $vehicle) }}" class="xf-btn pri" data-vehicle-edit>Edit</a>
            </div>
        </x-form-header>

        <div class="flex flex-wrap gap-1.5">
            @if($vehicle->is_default)<span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">Default</span>@endif
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $vehicle->is_active ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700' }}">{{ $vehicle->is_active ? 'Active' : 'Inactive' }}</span>
        </div>

        {{-- Key figures --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="text-xs font-semibold text-slate-500">Mileage</div><div class="mt-1 text-xl font-bold text-slate-900">{{ $kmpl($vehicle->effectiveMileage()) }}</div><div class="text-[11px] text-slate-400">{{ $vehicle->actual_mileage_kmpl ? 'measured' : 'set by you' }}</div></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="text-xs font-semibold text-slate-500">Last odometer</div><div class="mt-1 text-xl font-bold text-slate-900">{{ $lastOdometer ? number_format($lastOdometer).' km' : '—' }}</div></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="text-xs font-semibold text-slate-500">Fuel fills</div><div class="mt-1 text-xl font-bold text-slate-900">{{ (int) $fuelTotals->fills }}</div><div class="text-[11px] text-slate-400">{{ number_format((float) $fuelTotals->litres, 2) }} L · ₹{{ number_format((float) $fuelTotals->amount, 2) }}</div></div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="text-xs font-semibold text-slate-500">Odometer cycles</div><div class="mt-1 text-xl font-bold text-slate-900">{{ $cycleCount }}</div>@if($untrackedKm > 0)<div class="text-[11px] text-slate-400" data-untracked-total>{{ number_format($untrackedKm, 1) }} km untracked (skipped readings)</div>@endif</div>
        </div>

        {{-- Details --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm" data-vehicle-section="details">
            <h2 class="border-b border-slate-100 px-5 py-3 text-sm font-bold text-slate-900">Details</h2>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-3 px-5 py-4 text-sm sm:grid-cols-3">
                @foreach($details as $label => $text)
                    @if(filled($text))
                        <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="truncate font-semibold text-slate-900">{{ $text }}</dd></div>
                    @endif
                @endforeach
            </dl>
            @if($vehicle->notes)
                <p class="border-t border-slate-100 px-5 py-3 text-sm text-slate-600">{{ $vehicle->notes }}</p>
            @endif
        </section>

        {{-- Mileage history --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm" data-vehicle-section="mileage">
            <h2 class="border-b border-slate-100 px-5 py-3 text-sm font-bold text-slate-900">Mileage history <span class="font-normal text-slate-400">· fill to fill</span></h2>
            @if($mileage->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500">Two fuel fills with an odometer reading give the first figure.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-5 py-2.5">Fill on</th><th class="px-3 py-2.5">Odometer</th><th class="px-3 py-2.5 text-right">km</th><th class="px-3 py-2.5 text-right">Litres</th><th class="px-5 py-2.5 text-right">Mileage</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($mileage->take(12) as $sample)
                                <tr>
                                    <td class="px-5 py-2.5 whitespace-nowrap">{{ $sample['date']?->format('d M Y') }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-slate-500">{{ number_format($sample['from_odometer']) }} → {{ number_format($sample['to_odometer']) }}</td>
                                    <td class="px-3 py-2.5 text-right">{{ number_format($sample['km']) }}</td>
                                    <td class="px-3 py-2.5 text-right">{{ number_format($sample['litres'], 2) }}</td>
                                    <td class="px-5 py-2.5 text-right font-bold text-slate-900">{{ $kmpl($sample['kmpl']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Fuel fills --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm" data-vehicle-section="fuel">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
                <h2 class="text-sm font-bold text-slate-900">Fuel fills</h2>
                <a href="{{ route('petrol.index', $tabQuery) }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">All fills · add a fill →</a>
            </div>
            @if($fills->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500">No fuel fills yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-5 py-2.5">Date</th><th class="px-3 py-2.5 text-right">Litres</th><th class="px-3 py-2.5 text-right">Amount</th><th class="px-3 py-2.5 text-right">₹/L</th><th class="px-3 py-2.5 text-right">Odometer</th><th class="px-5 py-2.5">Station</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($fills as $fill)
                                <tr>
                                    <td class="px-5 py-2.5 whitespace-nowrap"><a href="{{ route('petrol.show', $fill) }}" class="font-semibold text-slate-900 hover:underline">{{ $fill->date?->format('d M Y') }}</a></td>
                                    <td class="px-3 py-2.5 text-right">{{ number_format((float) $fill->litres, 2) }}</td>
                                    <td class="px-3 py-2.5 text-right font-bold">₹{{ number_format((float) $fill->amount, 2) }}</td>
                                    <td class="px-3 py-2.5 text-right text-slate-500">{{ $fill->price_per_litre ? number_format((float) $fill->price_per_litre, 2) : '—' }}</td>
                                    <td class="px-3 py-2.5 text-right">{{ $fill->odometer ? number_format($fill->odometer) : '—' }}</td>
                                    <td class="px-5 py-2.5 text-slate-500">{{ $fill->petrol_station ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Odometer cycles --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm" data-vehicle-section="cycles">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
                <h2 class="text-sm font-bold text-slate-900">Odometer cycles</h2>
                <a href="{{ route('odometer.index', $tabQuery) }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">Readings · add a reading →</a>
            </div>
            @if($cycles->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500">No odometer cycles yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-5 py-2.5">Cycle</th><th class="px-3 py-2.5">Odometer</th><th class="px-3 py-2.5 text-right">km</th><th class="px-3 py-2.5 text-right">Litres</th><th class="px-3 py-2.5 text-right">Mileage</th><th class="px-5 py-2.5 text-right">₹/km</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($cycles as $cycle)
                                <tr>
                                    <td class="px-5 py-2.5"><a href="{{ route('odometer.show', $cycle) }}" class="font-semibold text-slate-900 hover:underline">{{ $cycle->title ?: 'Cycle #'.$cycle->id }}</a> <span class="ml-1 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $cycle->status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ ucfirst($cycle->status) }}</span></td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-slate-500">{{ $cycle->start_odometer ? number_format((float) $cycle->start_odometer) : '—' }} → {{ $cycle->end_odometer ? number_format((float) $cycle->end_odometer) : '…' }}@isset($untrackedBefore[$cycle->id])<span class="block text-[10px] text-amber-600" data-untracked-before>{{ number_format($untrackedBefore[$cycle->id], 1) }} km untracked before</span>@endisset</td>
                                    <td class="px-3 py-2.5 text-right">{{ $cycle->total_km !== null ? number_format((float) $cycle->total_km) : '—' }}</td>
                                    <td class="px-3 py-2.5 text-right">{{ $cycle->total_litres ? number_format((float) $cycle->total_litres, 2) : '—' }}</td>
                                    <td class="px-3 py-2.5 text-right font-bold">{{ $cycle->calculated_mileage ? $kmpl((float) $cycle->calculated_mileage) : '—' }}</td>
                                    <td class="px-5 py-2.5 text-right">{{ $cycle->cost_per_km ? '₹'.number_format((float) $cycle->cost_per_km, 2) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
