@props(['income', 'expenses', 'went', 'pairs', 'isCompared'])
{{-- Normal expenses against income. $went, $pairs: ReportCharts; $isCompared: the months are more than the dates of the report --}}
@php
    $service = App\Services\ReportService::class;
    $charts = app(App\Services\ReportCharts::class);
    $left = round($income - $expenses, 2);
@endphp
<section class="rp-sec">
    <div class="rp-sec-h"><h2>Expenses against income</h2><b @class(['is-over' => $left < 0])>{{ $service::rupees(abs($left)) }} {{ $left < 0 ? 'over' : 'left' }}</b></div>
    @if($went)
        <div class="rp-keep">
            <h3>Where the income went</h3>
            <div class="rp-went">
                <span>Income</span><span><span class="rp-split-bar" style="width: {{ round($went['width'], 2) }}%"><i style="flex: 1; background: #0f766e"></i></span></span>
                <span>Went to</span><span><span class="rp-split-bar">@foreach($went['parts'] as $part)<i style="flex: {{ $part['amount'] }} 1 0; background: {{ $part['color'] }}" title="{{ $part['name'] }} {{ $service::rupees($part['amount']) }}"></i>@endforeach</span></span>
            </div>
            <x-report.key :parts="array_map(fn (array $part): array => [...$part, 'text' => $went['over'] > 0 ? $service::rupees($part['amount']) : round($part['amount'] / $income * 100).'%'], $went['parts'])" />
            @if($went['over'] > 0)<p class="rp-note">{{ $service::rupees($went['over']) }} more was spent than came in.</p>@endif
        </div>
    @endif
    @if($pairs)
        <div class="rp-keep">
            <h3>{{ $pairs['title'] }}</h3>
            <div class="rp-slide">
                <div @class(['rp-cols', 'is-pairs', 'is-many' => count($pairs['columns']) > 6])>
                    @foreach($pairs['columns'] as $column)
                        <div>
                            <div class="rp-pair">
                                @foreach(['income' => ['Income', '#0f766e'], 'expenses' => ['Expenses', '#fb7185']] as $name => [$label, $color])
                                    <div title="{{ $label }} {{ $service::rupees($column[$name]) }}"><b>{{ $charts->short($column[$name]) }}</b><i style="height: {{ $column[$name] > 0 ? round(max($column[$name] / $pairs['max'] * 110, 2), 1) : 0 }}px; background: {{ $color }}"></i></div>
                                @endforeach
                            </div>
                            <span>{{ $column['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <x-report.key :parts="[['name' => 'Income', 'color' => '#0f766e'], ['name' => 'Expenses', 'color' => '#fb7185']]" />
            <p class="rp-note">Normal expenses only.@if($isCompared) The months before are there to compare.@endif</p>
        </div>
    @endif
</section>
