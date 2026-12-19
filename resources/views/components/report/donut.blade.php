@props(['parts', 'word'])
{{-- $parts: ReportCharts::few(). The names and amounts are in the bars beside it --}}
@php
    $total = array_sum(array_column($parts, 'amount'));
    $round = 2 * M_PI * 62;
    $at = 0;
    $text = App\Services\ReportService::rupees($total);
@endphp
@if($total > 0)
    <svg class="rp-donut" viewBox="0 0 170 170" role="img" aria-label="{{ $word }}: {{ collect($parts)->map(fn ($part) => $part['name'].' '.App\Services\ReportService::rupees($part['amount']))->implode(', ') }}">
        <g transform="rotate(-90 85 85)" fill="none" stroke-width="24">
            @foreach($parts as $part)
                @php $width = $part['amount'] / $total * $round; @endphp
                <circle cx="85" cy="85" r="62" stroke="{{ $part['color'] }}" stroke-dasharray="{{ round(max($width - (count($parts) > 1 ? 2 : 0), 1), 2) }} {{ round($round, 2) }}" stroke-dashoffset="{{ round(-$at, 2) }}"><title>{{ $part['name'] }} {{ App\Services\ReportService::rupees($part['amount']) }}</title></circle>
                @php $at += $width; @endphp
            @endforeach
        </g>
        <text x="85" y="86" style="font-size: {{ round(min(17, 158 / mb_strlen($text)), 1) }}px">{{ $text }}</text>
        <text class="is-small" x="85" y="103">{{ $word }}</text>
    </svg>
@endif
