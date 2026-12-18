{{-- Sort a history by date or amount: $sort (by, dir). Pressing the one in use turns it around. --}}
<nav class="rc-sort" aria-label="Sort">
    <span>Sort by</span>
    @foreach(['date' => ['Date', 'newest first', 'oldest first'], 'amount' => ['Amount', 'highest first', 'lowest first']] as $by => [$label, $down, $up])
        @php
            $isOn = $sort['by'] === $by;
            $next = $isOn && $sort['dir'] === 'desc' ? 'asc' : 'desc';
        @endphp
        <a href="{{ request()->fullUrlWithQuery(['sort' => $by, 'dir' => $next, 'page' => null]) }}" @class(['is-on' => $isOn]) @if($isOn) aria-current="true" @endif title="Show {{ $next === 'desc' ? $down : $up }}">{{ $label }}@if($isOn) <i aria-hidden="true">{{ $sort['dir'] === 'desc' ? '↓' : '↑' }}</i><small>{{ $sort['dir'] === 'desc' ? $down : $up }}</small>@endif</a>
    @endforeach
</nav>
