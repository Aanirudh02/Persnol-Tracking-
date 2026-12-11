@props([
    'records',
])

{{-- Phase 2.5b: change, money back and "waiting to be paid back" under an expense amount (one row or a group) --}}
@php
    $records = collect($records);
    $changeLines = $records->filter(fn ($record) => $record->changeReceived() > 0);
    $moneyBack = round((float) $records->sum(fn ($record) => $record->moneyBackTotal()), 2);
    $net = round((float) $records->sum(fn ($record) => $record->netAmount()), 2);
    $stillDue = round((float) $records->sum(fn ($record) => $record->payBackStillDue()), 2);
@endphp

@foreach($changeLines as $record)
    <span class="block text-[10px] font-medium text-slate-500">{{ $record->changeCameBackTheSameWay() ? $record->changeBackMethod() : ($record->payment_method ?: 'Cash') }}: gave ₹{{ number_format($record->totalAmount() + $record->changeReceived(), 2) }} · change ₹{{ number_format($record->changeReceived(), 2) }}{{ $record->changeCameBackTheSameWay() ? '' : ' by '.$record->changeBackMethod() }}</span>
@endforeach
@if($moneyBack > 0)
    <span class="block text-[10px] font-semibold text-teal-700">↩ ₹{{ number_format($moneyBack, 2) }} back · net ₹{{ number_format($net, 2) }}</span>
@endif
@if($stillDue > 0)
    <span class="block text-[10px] font-semibold text-amber-700">⏳ ₹{{ number_format($stillDue, 2) }} to be paid back</span>
@endif
