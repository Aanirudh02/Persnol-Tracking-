@props(['chart'])
{{-- $chart: ReportCharts::stacks() --}}
@php
    $charts = app(App\Services\ReportCharts::class);
    $isMany = count($chart['columns']) > 6;
@endphp
<div class="rp-keep">
    <h3>{{ $chart['title'] }}</h3>
    <div class="rp-slide">
        <div @class(['rp-cols', 'is-many' => $isMany])>
            @foreach($chart['columns'] as $column)
                <div>
                    <b>{{ $isMany ? $charts->short($column['total']) : App\Services\ReportService::rupees($column['total']) }}</b>
                    <div class="rp-stack">
                        @foreach($column['parts'] as $part)
                            <i style="height: {{ round(max($part['amount'] / $chart['max'] * 120, 2), 1) }}px; background: {{ $part['color'] }}" title="{{ $part['name'] }} {{ App\Services\ReportService::rupees($part['amount']) }}"></i>
                        @endforeach
                    </div>
                    <span>{{ $column['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
    <x-report.key :parts="$chart['key']" />
</div>
