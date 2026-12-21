<x-app-layout title="Calendar">
    @php
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $link = fn (Carbon\CarbonInterface $to, bool $isDay = false): string => route('calendar', $isDay ? ['date' => $to->toDateString()] : ['month' => $to->format('Y-m')]);
        $words = ['note' => ['note', 'notes'], 'todo' => ['to-do', 'to-dos'], 'other' => ['other', 'others']];
        $today = today()->toDateString();
        $onDay = $days->get($day->toDateString(), collect());
    @endphp
    <div class="space-y-5" data-calendar>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Calendar</h1>
                <p class="text-sm text-slate-500">Press a day to see everything on it.</p>
            </div>
            <form method="GET" action="{{ route('calendar') }}" class="hub-month" data-no-fe>
                <a href="{{ $link($month->copy()->subMonthNoOverflow()) }}" class="bulk-btn" aria-label="The month before">&lsaquo;</a>
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Month" onchange="this.value && this.form.submit()">
                <a href="{{ $link($month->copy()->addMonthNoOverflow()) }}" class="bulk-btn" aria-label="The month after">&rsaquo;</a>
                @unless($month->isSameMonth(today()))<a href="{{ route('calendar') }}" class="bulk-btn">Today</a>@endunless
            </form>
        </div>

        <div class="cal-kinds" role="group" aria-label="What to show">
            @foreach($kinds as $kind => $label)
                <label class="is-{{ $kind }}"><input type="checkbox" data-cal-kind="{{ $kind }}" checked autocomplete="off"> {{ $label }}</label>
            @endforeach
        </div>

        <div class="cal">
            <section class="rc-card cal-month" aria-label="{{ $month->format('F Y') }}">
                @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<span class="cal-weekday">{{ $weekday }}</span>@endforeach
                @for($blank = 1; $blank < $month->dayOfWeekIso; $blank++)<span class="cal-day is-blank"></span>@endfor
                @foreach(range(1, $month->daysInMonth) as $number)
                    @php
                        $date = $month->copy()->setDay($number);
                        $key = $date->toDateString();
                        $byKind = $days->get($key, collect())->groupBy('kind');
                    @endphp
                    <a href="{{ $link($date, true) }}#day" @class(['cal-day', 'is-today' => $key === $today, 'is-on' => $date->equalTo($day)]) @if($date->equalTo($day)) aria-current="date" @endif aria-label="{{ $date->format('l, j F Y') }}">
                        <b>{{ $number }}</b>
                        @foreach($kinds as $kind => $label)
                            @continue(! $byKind->has($kind))
                            <span class="cal-ev is-{{ $kind }}">{{ isset($words[$kind]) ? $byKind[$kind]->count().' '.$words[$kind][$byKind[$kind]->count() === 1 ? 0 : 1] : '₹'.number_format((float) $byKind[$kind]->sum('amount')) }}@if($kind === 'personal')<i> personal</i>@endif</span>
                        @endforeach
                    </a>
                @endforeach
                @for($blank = $month->copy()->endOfMonth()->dayOfWeekIso; $blank < 7; $blank++)<span class="cal-day is-after is-blank"></span>@endfor
            </section>

            <section class="rc-card cal-list" id="day" aria-labelledby="day-name">
                <div class="rc-card-head items-center justify-between">
                    <h2 id="day-name">{{ $day->isToday() ? 'Today, ' : '' }}{{ $day->format('l, j F') }}</h2>
                    <button type="button" class="bulk-btn" onclick="window.openQuickAdd()">+ Add</button>
                </div>
                @foreach($kinds as $kind => $label)
                    @php $events = $onDay->where('kind', $kind); @endphp
                    @continue($events->isEmpty())
                    <div class="cal-group is-{{ $kind }}">
                        <h3><span>{{ $label }}</span>@unless(isset($words[$kind]))<span>{{ $money((float) $events->sum('amount')) }}</span>@endunless</h3>
                        @foreach($events as $event)
                            <a href="{{ $event['url'] }}" class="hub-line"><span><b>{{ $event['name'] }}</b><small>{{ $event['detail'] }}</small></span>@if($event['amount'] !== null)<strong>{{ $money($event['amount']) }}<x-back-note :amount="$event['back']" class="text-right" /></strong>@else<i aria-hidden="true">&rsaquo;</i>@endif</a>
                        @endforeach
                    </div>
                @endforeach
                <p class="cal-none" data-cal-none @if($onDay->isNotEmpty()) hidden @endif>Nothing on this day.</p>
                <p class="cal-more"><a href="{{ route('timeline', ['date' => $day->toDateString()]) }}" class="hub-more">See the day by the clock</a></p>
            </section>
        </div>
    </div>
</x-app-layout>
