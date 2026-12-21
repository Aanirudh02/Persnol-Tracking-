@props([
    'amount' => 0,
    'word' => 'back',
])

{{-- What came back (or, for income, was given back) and is already taken off the amount next to it --}}
@if($amount > 0)
    <span {{ $attributes->class('block text-[10px] font-semibold text-teal-700 dark:text-teal-400') }}>↩ ₹{{ number_format($amount, 2) }} {{ $word }}</span>
@endif
