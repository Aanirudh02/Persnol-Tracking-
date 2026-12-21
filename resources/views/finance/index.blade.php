<x-app-layout title="Finance Hub">
    @php
        $money = fn (float $amount): string => ($amount < 0 ? '-' : '').'₹'.number_format(abs($amount), 2);
        $isCurrent = $month->isSameMonth(today());
        $monthName = $month->format('F Y');
        $link = fn (string $tab, $at): string => route('finance.index', array_filter(['view' => $tab === 'all' ? null : $tab, 'month' => $at->isSameMonth(today()) ? null : $at->format('Y-m')]));
        $previousMonth = $month->copy()->subMonthsNoOverflow(1);
        $nextMonth = $month->copy()->addMonthsNoOverflow(1);
        $listRoute = ['all' => 'all-expenses.index', 'personal' => 'personal-expenses.index', 'normal' => 'expenses.index'][$view];
    @endphp
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Finance Hub</h1>
                <p class="text-sm text-slate-500">What you spent, what is coming, and what needs you.</p>
            </div>

            <div class="flex flex-wrap gap-2 text-xs">
                <a href="{{ route('expenses.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Expenses</a>
                <a href="{{ route('income.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Income</a>
                <a href="{{ route('savings.index') }}" class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 font-bold text-emerald-800 hover:bg-emerald-100">🏦 Savings & Funds</a>
                <a href="{{ route('daily-balances.index') }}" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 font-bold text-amber-800 hover:bg-amber-100">🧾 Daily Cash Register</a>
                <a href="{{ route('finance.gpay-auditor.index') }}" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 font-bold text-emerald-800 hover:bg-emerald-100">📱 GPay Auditor</a>
                <a href="{{ route('approximations.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Approximation</a>
                <a href="{{ route('friends.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Friends & Splits</a>
                <a href="{{ route('classification.index') }}" class="rounded-xl border border-violet-200 bg-violet-50 px-3 py-2 font-bold text-violet-700 hover:bg-violet-100">🏷️ Classifications</a>
                <a href="{{ route('settings.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">Settings</a>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="scroll-tabs" aria-label="Finance Hub">
                @foreach(App\Services\FinanceHubService::VIEWS as $tab => $label)
                    <a href="{{ $link($tab, $month) }}" @class(['ct-tab', 'is-on' => $view === $tab]) @if($view === $tab) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('finance.index') }}" class="hub-month" data-no-fe>
                @if($view !== 'all')
                    <input type="hidden" name="view" value="{{ $view }}">
                @endif
                <a href="{{ $link($view, $previousMonth) }}" class="bulk-btn" aria-label="{{ $previousMonth->format('F Y') }}">&lsaquo;</a>
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" aria-label="Month" onchange="this.value && this.form.submit()">
                @if($isCurrent)
                    <span class="bulk-btn opacity-40" aria-hidden="true">&rsaquo;</span>
                @else
                    <a href="{{ $link($view, $nextMonth) }}" class="bulk-btn" aria-label="{{ $nextMonth->format('F Y') }}">&rsaquo;</a>
                @endif
            </form>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @if($sections['show_total_expense'])
                <div class="rc-stat">
                    <p>Spent in {{ $monthName }}</p>
                    <b class="text-rose-700">{{ $money($spent['total']) }}</b>
                    <x-back-note :amount="$spent['back']" />
                    <small><x-recurring.change :now="$spent['soFar']" :before="$spent['before']" /> against {{ $spent['beforeLabel'] }} ({{ $money($spent['before']) }})</small>
                    @if($view === 'all')
                        <small>Normal {{ $money($spent['byBook']['normal'] ?? 0) }} · Personal {{ $money($spent['byBook']['personal'] ?? 0) }}</small>
                        @if($spent['copied'] > 0)
                            <small>{{ $money($spent['copied']) }} is in both lists and counted once, under Personal.</small>
                        @endif
                    @elseif($view === 'normal' && $spent['copied'] > 0)
                        <small>{{ $money($spent['copied']) }} of this is also in Personal expenses.</small>
                    @endif
                </div>
            @endif
            @if($isCurrent)
                <div class="rc-stat">
                    <p>Spent this week</p>
                    <b>{{ $money($spent['week']) }}</b>
                    <x-back-note :amount="$spent['weekBack']" />
                    @if($view !== 'personal')
                        <small>Income this week {{ $money($weeklyStats['total_income']) }}</small>
                    @endif
                </div>
            @endif
            @if($view !== 'personal')
                <div class="rc-stat">
                    <p>Income in {{ $monthName }}</p>
                    <b class="text-emerald-700">{{ $money($stats['total_income']) }}</b>
                    <x-back-note :amount="$stats['income_back']" word="given back" />
                    <small>Left after normal expenses {{ $money($stats['net_savings']) }}</small>
                    @if($stats['voluntary_spend'] > 0)
                        <small>Voluntary, not counted: {{ $money($stats['voluntary_spend']) }}</small>
                    @endif
                </div>
                @if($sections['show_current_balance'])
                    <div class="rc-stat">
                        <p>Current Balance</p>
                        <b class="{{ $currentBalance < 0 ? 'text-rose-700' : '' }}">{{ $money($currentBalance) }}</b>
                        @if(abs($next['after'] - $currentBalance) > 0.009)
                            <small>About {{ $money($next['after']) }} after the next month of Coming up{{ $view === 'all' ? ', family items not counted' : '' }}</small>
                        @endif
                    </div>
                @endif
            @endif
        </div>

        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <section class="rc-card" aria-labelledby="hub-attention">
                <div class="rc-card-head"><h2 id="hub-attention">Needs attention</h2></div>
                <ul class="divide-y divide-slate-100">
                    @forelse($attention as $item)
                        <li><a href="{{ $item['url'] }}" class="hub-line"><span><b>{{ $item['text'] }}</b><small>{{ $item['detail'] }}</small></span><i aria-hidden="true">&rsaquo;</i></a></li>
                    @empty
                        <li class="p-5 text-sm text-slate-500">Nothing needs you now.</li>
                    @endforelse
                </ul>
            </section>

            @if($limits->isNotEmpty())
                @php
                    $limitGroups = $limits->flatMap(fn (array $of, string $book): array => [ucfirst($book).' expenses' => $of['all'], ucfirst($book).' categories' => $of['categories']])->filter->isNotEmpty();
                @endphp
                <section class="rc-card" aria-labelledby="hub-limits">
                    <div class="rc-card-head justify-between"><h2 id="hub-limits">My limits</h2><a href="{{ route('limits.index', $view === 'personal' ? ['book' => 'personal'] : []) }}" class="hub-more">{{ $limitGroups->isEmpty() ? 'Open Limits' : 'See history' }}</a></div>
                    @foreach($limitResults as $result)
                        <form method="POST" action="{{ route('limits.seen') }}" class="rc-ask border-b border-slate-100" data-no-fe>
                            @csrf
                            <input type="hidden" name="key" value="{{ $result['key'] }}">
                            <div><b @class(['is-over' => $result['isOver']])>{{ $result['text'] }}</b><span>{{ $result['detail'] }}</span></div>
                            <button type="submit" class="bulk-btn">Close</button>
                        </form>
                    @endforeach
                    <div class="hub-bars">
                        @forelse($limitGroups as $group => $groupLimits)
                            <h3 class="text-xs font-semibold text-slate-500">{{ $group }}</h3>
                            @foreach($groupLimits as $limit)
                                <div>
                                    <p><span>{{ ucfirst($limit['label']) }}{{ $limit['category_id'] ? ', '.$limit['when'] : '' }}</span><span @class(['font-semibold text-rose-700' => $limit['left'] < 0])>{{ $limit['left'] < 0 ? $money(-$limit['left']).' over' : $money($limit['left']).' left' }}<b>{{ $money($limit['spent']) }} of {{ $money($limit['limit']) }}</b></span></p>
                                    <i><u @class(['is-over' => $limit['left'] < 0, 'is-near' => $limit['left'] >= 0 && $limit['percent'] >= App\Services\SpendingLimitService::WARN_AT]) style="width: {{ min(100, $limit['percent']) }}%"></u></i>
                                </div>
                            @endforeach
                        @empty
                            <p class="text-sm text-slate-500">No limits yet. Set them in Settings, My choices.</p>
                        @endforelse
                    </div>
                </section>
            @endif

            <section class="rc-card" aria-labelledby="hub-next">
                <div class="rc-card-head justify-between"><h2 id="hub-next">Coming up</h2><a href="{{ route('coming-up.index') }}" class="hub-more">{{ $next['more'] > 0 ? 'See all, '.$next['more'].' more' : 'Open' }}</a></div>
                <ul class="divide-y divide-slate-100">
                    @forelse($next['rows'] as $row)
                        <li>
                            <a href="{{ $row['add_url'] }}" class="hub-line" title="{{ $row['add_label'] }}">
                                <span><b>{{ $row['name'] }}</b><small>{{ $row['kind'] }}{{ $row['planned'] ? ', predicted' : '' }}</small><small><x-recurring.due :date="$row['date']" /></small></span>
                                <em class="{{ $row['incoming'] ? 'text-emerald-700' : '' }}">{{ $row['amount'] === null ? 'Not known yet' : ($row['about'] ? 'about ' : '').$money($row['amount']) }}</em>
                            </a>
                        </li>
                    @empty
                        <li class="p-5 text-sm text-slate-500">Nothing is due in the next month.</li>
                    @endforelse
                </ul>
            </section>

            @foreach([
                ['show_expense_by_category', 'Expense By Category', 'categories'],
                ['show_expense_by_payment_type', 'Expense By Payment Type', 'methods'],
                [null, 'Who Paid', 'people'],
            ] as [$section, $heading, $key])
                @continue(($section !== null && ! $sections[$section]) || ($key === 'people' && $view !== 'personal'))
                <section class="rc-card" aria-label="{{ $heading }}">
                    <div class="rc-card-head"><h2>{{ $heading }}</h2><p>Change against {{ $spent['beforeLabel'] }}</p></div>
                    <div class="hub-bars">
                        @forelse($spent[$key] as $line)
                            <div>
                                <p><span>{{ $line['name'] }}</span><span><x-recurring.change :now="$line['total']" :before="$line['before']" /> <b>{{ $money($line['total']) }}</b></span></p>
                                <i><u style="width: {{ $spent['soFar'] > 0 ? min(100, round($line['total'] / $spent['soFar'] * 100, 1)) : 0 }}%"></u></i>
                            </div>
                        @empty
                            <p class="text-sm text-slate-500">No expenses in {{ $monthName }}.</p>
                        @endforelse
                    </div>
                </section>
            @endforeach

            @foreach(['biggest' => 'Biggest expenses', 'recent' => 'Recent expenses'] as $key => $heading)
                <section class="rc-card" aria-label="{{ $heading }}">
                    <div class="rc-card-head justify-between"><h2>{{ $heading }}</h2><a href="{{ route($listRoute) }}" class="hub-more">See all</a></div>
                    <ul class="divide-y divide-slate-100">
                        @forelse($spent[$key] as $line)
                            <li>
                                <a href="{{ $line['url'] }}" class="hub-line">
                                    <span><b>{{ $line['name'] }} @if($line['approx'])<x-approx-badge />@endif</b><small>{{ $line['date']->format('d M Y') }} · {{ $line['category'] }}{{ $view === 'all' ? ' · '.ucfirst($line['book']) : '' }}{{ $line['by'] && $line['by'] !== 'Me' ? ' · paid by '.$line['by'] : '' }}</small></span>
                                    <em>{{ $money($line['amount']) }}<x-back-note :amount="$line['back']" class="not-italic" /></em>
                                </a>
                            </li>
                        @empty
                            <li class="p-5 text-sm text-slate-500">No expenses in {{ $monthName }}.</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>

        @if($view !== 'personal' && $sections['show_wallet_balances'])
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                @foreach($wallets as $wallet)
                    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:rounded-3xl sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ $wallet->payment_method }}</span>
                            @if($wallet->is_enabled)
                                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">Enabled</span>
                            @endif
                        </div>
                        <div class="mt-2 break-words text-lg font-bold sm:text-xl {{ $wallet->current_balance >= 0 ? 'text-slate-900' : 'text-rose-600' }}">₹{{ number_format($wallet->current_balance, 2) }}</div>
                        <div class="text-xs text-slate-500">Opening ₹{{ number_format($wallet->opening_balance, 2) }}</div>
                    </div>
                @endforeach
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:rounded-3xl sm:p-5">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Open Credits</span>
                    <div class="mt-2 break-words text-lg font-bold sm:text-xl text-rose-600">₹{{ number_format($openCredits, 2) }}</div>
                </div>
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:rounded-3xl sm:p-5">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Open Debts</span>
                    <div class="mt-2 break-words text-lg font-bold sm:text-xl text-emerald-600">₹{{ number_format($openDebts, 2) }}</div>
                </div>
            </div>
        @endif

        @if($view !== 'personal' && $sections['show_friend_overview'])
            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Friends Overview</h2>
                        <p class="text-xs text-slate-500">Canonical balance = splits + credit/debt remaining + settlements.</p>
                    </div>
                    <div class="text-xs text-slate-500">
                        Owed to you <strong class="text-emerald-600">₹{{ number_format($totalOwedToMe, 2) }}</strong>
                        <span class="mx-1">&bull;</span>
                        You owe <strong class="text-rose-600">₹{{ number_format($totalIOwe, 2) }}</strong>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @forelse($friendBalances as $row)
                        <div class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <span class="min-w-0 font-bold text-slate-900 [overflow-wrap:anywhere]">{{ $row['friend']->name }}</span>
                                <span class="mt-0.5 shrink-0 whitespace-nowrap text-xs font-bold {{ $row['balance']['net'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                    {{ $row['balance']['net'] >= 0 ? '+₹'.number_format($row['balance']['net'], 2) : '-₹'.number_format(abs($row['balance']['net']), 2) }}
                                </span>
                            </div>
                            <div class="mt-2 text-xs text-slate-500">
                                <p>You owe: ₹{{ number_format($row['balance']['i_owe_friend'], 2) }}</p>
                                <p>Owes you: ₹{{ number_format($row['balance']['friend_owes_me'], 2) }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">No friends added yet.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
