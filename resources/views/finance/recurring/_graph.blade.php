{{-- The graph of one item or suggestion: $points, $isCounted, $money --}}
@if($points->count() > 1)
    <section class="rc-card p-4 sm:p-5">
        <h2 class="mb-3 text-sm font-bold text-slate-900">{{ $isCounted ? 'Total each month' : 'Amount each time' }}</h2>
        <div class="h-56"><canvas data-rec-chart="{{ $points->toJson() }}" role="img" aria-label="{{ $points->map(fn (array $point): string => $point['label'].' '.$money($point['amount']))->join(', ') }}"></canvas></div>
    </section>
@endif
