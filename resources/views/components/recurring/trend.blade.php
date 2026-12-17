@props(['entries'])
{{-- The last amounts as a small line; the history page has the full chart and table. --}}
@php
    $amounts = $entries->pluck('amount')->values();
    $low = $amounts->min();
    $range = $amounts->max() - $low;
    $x = fn (int $index): float => round(5 + $index * 80 / max(1, $amounts->count() - 1), 1);
    $y = fn (float $amount): float => round($range > 0 ? 21 - ($amount - $low) / $range * 16 : 13, 1);
    $words = $entries->map(fn (array $entry): string => $entry['date']->format('d M Y').' ₹'.number_format($entry['amount'], 2));
@endphp
@if($amounts->count() < 2)
    <span class="text-slate-400">–</span>
@else
    <svg width="90" height="26" viewBox="0 0 90 26" role="img" aria-label="Amounts: {{ $words->join(', ') }}" class="inline-block">
        <title>{{ $words->join("\n") }}</title>
        <polyline points="{{ $amounts->map(fn (float $amount, int $index): string => $x($index).','.$y($amount))->join(' ') }}" fill="none" stroke="#334155" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
        <circle cx="{{ $x($amounts->count() - 1) }}" cy="{{ $y($amounts->last()) }}" r="4" fill="#0f172a"/>
    </svg>
@endif
