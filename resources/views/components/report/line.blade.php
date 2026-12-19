@props(['chart', 'narrow', 'note' => ''])
{{-- $chart, $narrow: ReportCharts::left() for the paper and the computer, and for a phone --}}
@php
    $rupees = App\Services\ReportService::rupees(...);
    $isShort = $chart['left'] < 0;
@endphp
<div class="rp-keep">
    <h3 class="rp-split"><span>Money left, day by day</span><span @class(['is-over' => $isShort])>{{ $rupees(abs($chart['left'])) }} {{ $isShort ? 'over' : 'left' }}</span></h3>
    @foreach([$chart, $narrow] as $chart)
    <svg @class(['rp-line', 'is-narrow' => $loop->last]) viewBox="0 0 {{ $chart['width'] }} 176" role="img" aria-label="Money left after expenses, {{ $rupees($chart['left']) }} at the end">
        <g stroke="#e2e8f0">@foreach($chart['grid'] as $grid)<path d="M46 {{ $grid['y'] }}H{{ $chart['width'] - 28 }}"/>@endforeach</g>
        @foreach($chart['grid'] as $grid)
            @if($loop->even || $loop->first || $loop->count < 6)<text x="38" y="{{ $grid['y'] + 4 }}" text-anchor="end">{{ $grid['label'] }}</text>@endif
        @endforeach
        <path d="{{ $chart['area'] }}" fill="#0d9488" opacity=".12"/>
        <path d="M46 {{ $chart['zero'] }}H{{ $chart['width'] - 28 }}" stroke="#94a3b8"/>
        <path d="{{ $chart['line'] }}" fill="none" stroke="#0d9488" stroke-width="2" stroke-linejoin="round"/>
        @foreach($chart['dots'] as $dot)<circle cx="{{ $dot['x'] }}" cy="{{ $dot['y'] }}" r="4.5" fill="#0d9488" stroke="#fff" stroke-width="2"/>@endforeach
        @foreach($chart['labels'] as $label)<text class="is-strong" x="{{ $label['x'] }}" y="{{ $label['y'] }}" text-anchor="{{ $label['anchor'] }}">{{ $label['text'] }}</text>@endforeach
        @foreach($chart['days'] as $day)<text x="{{ $day['x'] }}" y="168" text-anchor="middle">{{ $day['label'] }}</text>@endforeach
    </svg>
    @endforeach
    <p class="rp-note">Goes up when income comes and down with each normal expense. Starts at ₹0 on the first day.@if($chart['lowest'] < 0) Lowest on {{ $chart['lowestOn'] }}: <span class="whitespace-nowrap">{{ $rupees($chart['lowest']) }}</span>.@endif {{ $note }}</p>
</div>
