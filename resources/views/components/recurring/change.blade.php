@props(['now', 'before', 'incoming' => false])
{{-- How much an amount changed. More is green for income and red for expenses; the sign says it without colour. --}}
@php
    $difference = round((float) $now - (float) $before, 2);
    $percent = (float) $before > 0 ? (int) round(abs($difference) / (float) $before * 100) : 0;
    $isGood = ($difference > 0) === $incoming;
@endphp
@if(abs($difference) < 0.01)
    <span class="text-slate-500">Same</span>
@else
    <span class="whitespace-nowrap font-semibold tabular-nums {{ $isGood ? 'text-emerald-700' : 'text-rose-700' }}">{{ $difference > 0 ? '+' : '−' }}₹{{ number_format(abs($difference), fmod($difference, 1.0) === 0.0 ? 0 : 2) }}{{ $percent > 0 ? ' ('.$percent.'%)' : '' }}</span>
@endif
