@props([
    'amount' => 0,
])

{{-- The refunds and money paid back that are already taken off the amount next to it --}}
@if($amount > 0)
    <span {{ $attributes->class('block text-[10px] font-semibold text-teal-700 dark:text-teal-400') }}>↩ ₹{{ number_format($amount, 2) }} back</span>
@endif
