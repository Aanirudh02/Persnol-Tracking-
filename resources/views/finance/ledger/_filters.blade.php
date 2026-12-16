{{-- Status buttons with counts + a search box. $statuses: key => label, '' is All. $keep: query values to carry. --}}
@php
    $currentStatus = (string) request('status', '');
    $keep = $keep ?? [];
@endphp
<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="scroll-tabs !gap-1.5" role="group" aria-label="Status">
        @foreach(['' => 'All'] + $statuses as $statusKey => $statusLabel)
            @if($statusKey === '' || ($statusCounts[$statusKey] ?? 0) > 0 || $currentStatus === $statusKey)
                <a href="{{ url()->current().'?'.http_build_query(array_filter([...$keep, 'q' => request('q'), 'status' => $statusKey], filled(...))) }}" @if($currentStatus === $statusKey) aria-current="true" @endif class="shrink-0 whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-semibold {{ $currentStatus === $statusKey ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $statusLabel }} <span class="opacity-60">{{ $statusCounts[$statusKey] ?? 0 }}</span></a>
            @endif
        @endforeach
    </div>
    <form method="GET" action="{{ url()->current() }}" class="flex w-full shrink-0 gap-2 sm:w-72">
        @foreach([...$keep, 'status' => $currentStatus] as $name => $value)
            @if(filled($value))
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
        <button class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Search</button>
    </form>
</div>
