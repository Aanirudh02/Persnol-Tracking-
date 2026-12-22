<x-app-layout :title="$title">
    @php
        $incoming = $book === 'income';
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $from = ['normal' => 'From normal Expenses only.', 'personal' => 'From Personal Expenses only.', 'income' => 'Income that comes again and again.'][$book];
        $isEmpty = $groups->isEmpty() && $stopped->isEmpty() && $paused->isEmpty();
        $upToDay = min(today()->day, today()->startOfMonth()->subMonthsNoOverflow(1)->daysInMonth);
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
                <p class="text-sm text-slate-500">{{ $from }} Nothing is added by itself.</p>
            </div>
            <a href="{{ route('recurring.create', $book) }}" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">+ Add recurring</a>
        </div>

        @include('finance.recurring._tabs', ['active' => $book])

        @include('finance.recurring._questions')

        <x-filter-box :action="route('recurring.index', $book)" :dates="$dates" :search="$search" hint="Search name or category" />

        @if($groups->isNotEmpty())
            <div @class(['grid grid-cols-2 gap-3', 'sm:grid-cols-3' => ! $isFiltered, 'sm:grid-cols-4' => $isFiltered])>
                @if($isFiltered)
                    <div class="rc-stat"><p>{{ $incoming ? 'Received' : 'Paid' }}: {{ $dates->label() }}</p><b>{{ $money($inPeriod) }}</b></div>
                @endif
                <div class="rc-stat"><p>This month so far</p><b>{{ $money($thisMonth) }}</b></div>
                <div class="rc-stat"><p>Last month, up to day {{ $upToDay }}</p><b>{{ $money($lastMonth) }}</b></div>
                <div class="rc-stat"><p>Change</p><b><x-recurring.change :now="$thisMonth" :before="$lastMonth" :incoming="$incoming" /></b></div>
            </div>
        @endif

        @foreach($groups as $group => $rows)
            @php $isCounted = $rows->first()['mark']->timing()->isCounted(); @endphp
            <section class="rc-card" aria-labelledby="rc-group-{{ $loop->index }}">
                <div class="rc-card-head"><h2 id="rc-group-{{ $loop->index }}">{{ $group }}</h2><p>{{ $isCounted ? 'Counted for the month, because single dates do not matter.' : 'Each amount is compared with the one before.' }}</p></div>
                <div class="rc-scroll">
                    <table class="rc">
                        <thead>
                            <tr>
                                <th>Name</th><th class="rc-w-timing">How often</th>
                                @if($isCounted)
                                    <th class="rc-num rc-w-m">Times this month</th><th class="rc-num rc-w-m">This month</th><th class="rc-num rc-w-l">Last month, same days</th><th class="rc-num rc-w-m">Change</th>
                                @else
                                    <th class="rc-num rc-w-m">Last amount</th><th class="rc-num rc-w-m">Change</th><th class="rc-w-s">Trend</th><th class="rc-w-next">Next</th>
                                @endif
                                <th class="rc-w-act"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                @php $mark = $row['mark']; @endphp
                                <tr id="recurring-{{ $mark->id }}">
                                    <td class="rc-name">
                                        <a href="{{ route('recurring.show', $mark) }}" data-under="{{ match (true) { $isCounted => $money($row['month_total']).' this month', $row['last'] !== null => $money($row['last']['amount']), default => '' } }}">{{ $mark->name }}</a>
                                        @if($mark->match === App\Models\RecurringMark::CATEGORY)
                                            <small>Everything in this category</small>
                                        @elseif($row['category'])
                                            <small>{{ $row['category'] }}</small>
                                        @endif
                                        @if($row['times'] > 1)
                                            <small>{{ $row['times'] }} times since {{ $row['first']['date']->format('d M Y') }} · {{ $money($row['total']) }} in all</small>
                                        @endif
                                        <a href="{{ route('recurring.show', $mark) }}" class="rc-history" aria-label="History: {{ $mark->name }}">History</a>
                                    </td>
                                    <td data-l="How often">
                                        <form method="POST" action="{{ route('recurring.timing', $mark) }}">
                                            @csrf
                                            <x-recurring.timing-select :value="$mark->timing()->value()" :label="'How often: '.$mark->name" data-submit class="rc-timing" />
                                        </form>
                                    </td>
                                    @if($isCounted)
                                        <td class="rc-num" data-l="Times this month"><span>{{ $row['month_times'] }}</span></td>
                                        <td class="rc-num" data-l="This month"><b>{{ $money($row['month_total']) }}</b></td>
                                        <td class="rc-num" data-l="Last month, same days"><span>{{ $money($row['last_month_total']) }}<small>{{ $row['last_month_times'] }} {{ Str::plural('time', $row['last_month_times']) }}</small></span></td>
                                        <td class="rc-num" data-l="Change"><x-recurring.change :now="$row['month_total']" :before="$row['last_month_total']" :incoming="$incoming" /></td>
                                    @else
                                        <td class="rc-num" data-l="Last amount">
                                            @if($row['last'])
                                                <span><b>{{ $money($row['last']['amount']) }}</b><small>{{ $row['last']['date']->format('d M Y') }}</small></span>
                                            @else
                                                <span class="text-slate-500">{{ $mark->usual_amount === null ? '–' : 'Usually '.$money((float) $mark->usual_amount) }}</span>
                                            @endif
                                        </td>
                                        <td class="rc-num" data-l="Change">
                                            @if($row['previous'])
                                                <span><x-recurring.change :now="$row['last']['amount']" :before="$row['previous']['amount']" :incoming="$incoming" />@if($row['last']['note'])<small title="{{ $row['last']['note'] }}">{{ Str::limit($row['last']['note'], 40) }}</small>@endif</span>
                                            @else
                                                <span class="text-slate-500">{{ $row['last'] ? 'First entry' : 'No entry yet' }}</span>
                                            @endif
                                        </td>
                                        <td data-l="Trend"><x-recurring.trend :entries="$row['trend']" /></td>
                                        <td data-l="Next">
                                            @if($row['next'])
                                                <x-recurring.due :date="$row['next']" />
                                            @else
                                                <span class="text-slate-500">Not enough entries yet</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="rc-act">@include('finance.recurring._actions')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach

        @if($isEmpty && $isFiltered)
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 shadow-sm">
                Nothing tracked matches these filters. Press <b class="text-slate-700">Reset</b> to see everything.
            </div>
        @elseif($isEmpty)
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 shadow-sm">
                Nothing is tracked yet. {{ $found->isNotEmpty() ? 'Track something the app found, or press' : 'Press' }} <b class="text-slate-700">Add recurring</b>, or choose Recurring in the Actions menu of an entry.
            </div>
        @endif

        @if($paused->isNotEmpty())
            <section class="rc-card" aria-labelledby="rc-paused">
                <div class="rc-card-head"><h2 id="rc-paused">Paused</h2><p>Not in the totals or Coming up.</p></div>
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>Name</th><th class="rc-w-m">Paused on</th><th class="rc-w-l">Runs again</th><th class="rc-num rc-w-m">Last amount</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($paused as $row)
                                @php $mark = $row['mark']; @endphp
                                <tr id="recurring-{{ $mark->id }}">
                                    <td class="rc-name"><a href="{{ route('recurring.show', $mark) }}" data-under="{{ $row['last'] ? $money($row['last']['amount']) : '' }}">{{ $mark->name }}</a><small>{{ $mark->timing()->label() }}</small><a href="{{ route('recurring.show', $mark) }}" class="rc-history" aria-label="History: {{ $mark->name }}">History</a></td>
                                    <td data-l="Paused on"><span>{{ $mark->paused_on->format('d M Y') }}</span></td>
                                    <td data-l="Runs again"><span>{{ $mark->paused_until?->format('d M Y') ?? 'When you resume it' }}</span></td>
                                    <td class="rc-num" data-l="Last amount"><span>{{ $row['last'] ? $money($row['last']['amount']) : '–' }}</span></td>
                                    <td class="rc-act">@include('finance.recurring._actions')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if($stopped->isNotEmpty())
            <section class="rc-card" aria-labelledby="rc-stopped">
                <div class="rc-card-head"><h2 id="rc-stopped">Stopped</h2><p>Kept for the history. Not in the totals or Coming up.</p></div>
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>Name</th><th class="rc-w-m">Stopped on</th><th>Reason</th><th class="rc-num rc-w-m">Last amount</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($stopped as $row)
                                @php
                                    $mark = $row['mark'];
                                    $isBack = $row['last'] && $mark->stopped_on && $row['last']['date']->gt($mark->stopped_on);
                                @endphp
                                <tr id="recurring-{{ $mark->id }}">
                                    <td class="rc-name">
                                        <a href="{{ route('recurring.show', $mark) }}" data-under="{{ $row['last'] ? $money($row['last']['amount']) : '' }}">{{ $mark->name }}</a>
                                        <small>Was {{ lcfirst($mark->timing()->label()) }}</small>
                                        @if($isBack)<span class="lg-pill bg-amber-100 text-amber-800">Entered again on {{ $row['last']['date']->format('d M Y') }}</span>@endif
                                        <a href="{{ route('recurring.show', $mark) }}" class="rc-history" aria-label="History: {{ $mark->name }}">History</a>
                                    </td>
                                    <td data-l="Stopped on"><span>{{ $mark->stopped_on?->format('d M Y') ?? '–' }}</span></td>
                                    <td data-l="Reason" class="[overflow-wrap:anywhere]"><span>{{ $mark->stop_reason ?: '–' }}</span></td>
                                    <td class="rc-num" data-l="Last amount"><span>{{ $row['last'] ? $money($row['last']['amount']) : '–' }}</span></td>
                                    <td class="rc-act">@include('finance.recurring._actions')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @include('finance.recurring._dialogs')
    </div>
</x-app-layout>
