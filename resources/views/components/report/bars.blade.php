@props(['parts'])
{{-- $parts: ReportCharts::totals(), each with its amount and share --}}
@php
    $total = array_sum(array_column($parts, 'amount'));
    $share = fn (float $amount): string => ($percent = $total > 0 ? $amount / $total * 100 : 0) > 0 && $percent < 1 ? '<1%' : round($percent).'%';
@endphp
<table class="rp-bars">
    <tbody>
        @foreach($parts as $part)
            <tr>
                <td><i class="rp-dot" style="background: {{ $part['color'] }}"></i>{{ $part['name'] }}</td>
                <td class="is-bar"><i style="width: {{ $parts[0]['amount'] > 0 ? round($part['amount'] / $parts[0]['amount'] * 100, 1) : 0 }}%; background: {{ $part['color'] }}"></i></td>
                <td class="is-num">{{ App\Services\ReportService::rupees($part['amount']) }}</td>
                <td class="is-num is-share">{{ $share($part['amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
