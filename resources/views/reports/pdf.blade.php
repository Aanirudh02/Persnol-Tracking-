@php
    $service = App\Services\ReportService::class;
    $charts = app(App\Services\ReportCharts::class);
    $hasCharts = in_array('charts', $show, true);
    $rupees = $service::rupees(...);
    $title = (count($put) === 1 ? $parts[$put[0]].($put[0] === $service::LIMITS ? '' : ' report') : 'Report').', '.$dates->title();
    $isOneYear = $dates->from !== null && $dates->to !== null && substr($dates->from, 0, 4) === substr($dates->to, 0, 4);
    $icon = app(App\Services\AccessService::class)->actor()->appIconUrl(96);
    $boxes = collect($money)->map(fn (array $section, string $key): array => [$parts[$key], $section['total']]);
    if (count($money) === 3) {
        $rest = round($money['income']['total'] - $money['expenses']['total'] - $money['personal']['total'], 2);
        $boxes->push([$rest < 0 ? 'Spent more than came in' : 'Left after both', abs($rest)]);
    }
@endphp
<x-app-layout :title="$title">
    <style>@page { size: A4; margin: 12mm; }</style>
    <div class="space-y-5">
        <div class="no-print flex flex-wrap items-center justify-between gap-3">
            <a href="{{ $back }}" class="bulk-btn">&larr; Back</a>
            <button type="button" onclick="window.print()" class="bulk-btn rec-dark">Save as PDF or print</button>
        </div>

        <article class="rp-sheet">
            <div class="rp-top">
                <div class="rp-logo">
                    @if($icon)<img src="{{ $icon }}" alt="">@else<i>LT</i>@endif
                    <span><b>{{ config('app.name', 'LifeTracker') }}</b><small>Personal OS</small></span>
                </div>
                <p><b>{{ auth()->user()->name }}</b>Made on {{ now()->format('j F Y') }}</p>
            </div>
            <h1>{{ $title }}</h1>
            @if($dates->days() !== $dates->title())<p class="rp-note">{{ $dates->days() }}</p>@endif

            @if($filters !== null)<p class="rp-note">{{ $filters === [] ? 'No filter, only the dates.' : 'Filters used: '.implode(' · ', $filters) }}</p>@endif

            @if($boxes->count() > 1)
                <div class="rp-sums">
                    @foreach($boxes as [$name, $amount])
                        <div><small>{{ $name }}</small><b>{{ $rupees($amount) }}</b></div>
                    @endforeach
                </div>
            @endif

            @if($against && $money['income']['total'] + $money['expenses']['total'] > 0)
                <x-report.against :income="$money['income']['total']" :expenses="$money['expenses']['total']" :went="$against['went']" :pairs="$against['pairs']" :is-compared="$against['isCompared']" />
            @endif

            @foreach($money as $key => $section)
                <section class="rp-sec">
                    <div class="rp-sec-h"><h2>{{ $parts[$key] }}</h2><b>{{ $rupees($section['total']) }}</b></div>
                    @if($section['note'])<p class="rp-note">{{ $section['note'] }}</p>@endif
                    @if($section['rows']->isEmpty())
                        <p class="rp-note">{{ $filters === null ? 'Nothing in these dates.' : 'Nothing was found with these filters.' }}</p>
                    @endif
                    @if($hasCharts && $section['rows']->isNotEmpty())
                        @if($key === 'income')
                            <div class="rp-two rp-keep">
                                @foreach(['category' => ['By source', 'income'], 'method' => ['By payment method', 'received']] as $by => [$heading, $word])
                                    @php $totals = $charts->totals($section['rows'], $by); @endphp
                                    <div><h3>{{ $heading }}</h3><x-report.donut :parts="$charts->few($totals)" :word="$word" /><x-report.bars :parts="$totals" /></div>
                                @endforeach
                            </div>
                            @if($left)<x-report.line :chart="$left" :narrow="$narrow" :note="($money['expenses']['note'] ?? null) === null ? '' : 'Expenses counted under Personal expenses are not taken off.'" />@endif
                        @else
                            @php
                                $totals = $charts->totals($section['rows']);
                                $stacks = $charts->stacks($section['rows'], $dates);
                            @endphp
                            <div @class(['rp-keep' => count($totals) <= 12])>
                                <h3>Totals by category</h3>
                                <div class="rp-duo"><x-report.donut :parts="$charts->few($totals)" word="spent" /><x-report.bars :parts="$totals" /></div>
                            </div>
                            @if($stacks)<x-report.stacks :chart="$stacks" />@endif
                        @endif
                    @endif
                    @if($key === 'income' && $section['rows']->isNotEmpty() && in_array('tallies', $show, true))
                        <h3>Tallied with expenses</h3>
                        <table class="rp-list">
                            <thead><tr><th>Income</th><th class="is-num">Amount</th><th class="is-num">Tallied</th><th class="is-extra is-meter"></th><th class="is-num">Left</th></tr></thead>
                            <tbody>
                                @foreach($section['rows'] as $row)
                                    <tr><td class="is-text">{{ $row['name'] }}</td><td class="is-num">{{ $rupees($row['amount']) }}</td><td class="is-num">{{ $rupees($row['tallied']) }}</td><td class="is-extra is-meter"><span><i style="width: {{ $row['amount'] > 0 ? round(min($row['tallied'] / $row['amount'], 1) * 100, 1) : 0 }}%"></i></span></td><td class="is-num">{{ $rupees($row['left']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @if($section['rows']->isNotEmpty() && in_array('list', $show, true))
                        <h3>Every entry</h3>
                        <table class="rp-list">
                            <thead><tr><th>Date</th><th>Details</th><th>{{ $key === 'income' ? 'Source' : 'Category' }}</th><th class="is-extra">{{ $key === 'income' ? 'Received by' : 'Paid with' }}</th><th class="is-num">Amount</th></tr></thead>
                            <tbody>
                                @foreach($section['rows'] as $row)
                                    <tr>
                                        <td class="is-date">{{ $row['date']->format($isOneYear ? 'd M' : 'd M Y') }}</td><td class="is-text">{{ $row['name'] }}</td>
                                        <td class="is-cat">@if($hasCharts)<i class="rp-dot" style="background: {{ $row['color'] ?? $charts::GREY }}"></i>@endif{{ $row['category'] }}</td><td class="is-extra">{{ $row['method'] }}</td><td class="is-num">{{ $rupees($row['amount']) }}@if(($row['back'] ?? 0) > 0)<small class="is-back">{{ $rupees($row['back']) }} {{ $section['word'] }}</small>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td colspan="3">Total, {{ $service::entries($section['rows']->count()) }}</td><td class="is-extra"></td><td class="is-num">{{ $rupees($section['total']) }}</td></tr></tfoot>
                        </table>
                    @endif
                </section>
            @endforeach

            @if($limits !== null)
                <section class="rp-sec">
                    <div class="rp-sec-h"><h2>Limits</h2></div>
                    @if($limits->isEmpty())
                        <p class="rp-note">No limit in these dates.</p>
                    @else
                        <table class="rp-list">
                            <thead><tr><th>For</th><th class="is-extra">When</th><th class="is-num">Limit</th><th class="is-num">Spent</th><th class="is-num">Left or over</th></tr></thead>
                            <tbody>
                                @foreach($limits as $limit)
                                    <tr>
                                        <td>{{ ucfirst($limit['book']) }}, {{ $limit['label'] === 'All expenses' ? 'all expenses' : $limit['label'] }}<small>{{ $limit['name'] }}</small></td><td class="is-extra">{{ $limit['name'] }}</td>
                                        <td class="is-num">{{ $limit['limit'] === null ? 'Changed' : $rupees($limit['limit']) }}</td><td class="is-num">{{ $rupees($limit['spent']) }}</td>
                                        <td @class(['is-num', 'is-over' => $limit['over'] > 0])>
                                            @if($limit['left'] === null){{ $limit['over'] === 0 ? 'All kept' : $limit['over'].' went over' }}@else{{ $rupees(abs($limit['left'])) }} {{ $limit['left'] < 0 ? 'over' : 'left' }}@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endif
        </article>
    </div>
</x-app-layout>
