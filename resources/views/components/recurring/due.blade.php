@props(['date'])
{{-- A next date, with how far it is. --}}
@php $days = (int) round(today()->diffInDays($date)); @endphp
<span class="rc-due">
    <span class="whitespace-nowrap">{{ $date->format('d M Y') }}</span>
    @if($days < 0)
        <span class="lg-pill bg-rose-100 text-rose-800">Late by {{ -$days }} {{ Str::plural('day', -$days) }}</span>
    @elseif($days === 0)
        <span class="lg-pill bg-amber-100 text-amber-800">Today</span>
    @else
        <span class="lg-pill bg-slate-100 text-slate-600">{{ $days === 1 ? 'Tomorrow' : 'In '.$days.' days' }}</span>
    @endif
</span>
