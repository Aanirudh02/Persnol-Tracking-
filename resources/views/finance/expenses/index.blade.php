<x-app-layout title="Expenses">
    <div class="space-y-6">
        <x-money-tabs active="expenses" />

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="expense-page-title text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Expenses</h1>
                <p class="text-xs text-slate-500">Your out-of-pocket spending: <span class="font-bold text-rose-600">₹{{ number_format($ownedTotalAmount ?? $totalAmount, 2) }}</span>@if(($totalFriendPaid ?? 0) > 0) <span class="text-slate-400 font-normal"> · Friend contributions: ₹{{ number_format($totalFriendPaid, 2) }} (tracked separately)</span>@endif</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('expenses.breakdown') }}" style="background-color: #4f46e5; color: #ffffff;" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs shadow-md shadow-indigo-600/20 flex items-center gap-1.5 transition active:scale-95">
                    <span>📊</span> Month-Wise & Petrol Hub
                </a>
                <a href="{{ route('statements.create', ['type' => 'normal']) }}" style="background-color: #0d9488; color: #ffffff;" class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-500 text-white font-bold text-xs shadow-md shadow-teal-600/20 flex items-center gap-1.5 transition active:scale-95">
                    <span>📄</span> Take Statement
                </a>
                <button type="button" onclick="openCalcModal()" style="background-color: #7c3aed; color: #ffffff;" class="px-4 py-2.5 rounded-xl bg-purple-600 hover:purple-500 text-white font-bold text-xs shadow-md shadow-purple-600/20 flex items-center gap-1.5 transition active:scale-95 cursor-pointer">
                    <span>🧮</span> Calculate by Category
                </button>
                <a href="{{ route('expenses.create') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-sm flex items-center gap-1.5 self-start transition active:scale-95 cursor-pointer">
                    <span>+</span> Add Expense
                </a>
            </div>
        </div>

        <!-- Metric Summary Cards (Compact 3-Card Grid) -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
            <!-- Card 1: Total Expense -->
            <div class="rounded-2xl border border-rose-100 dark:border-rose-950/40 bg-white dark:bg-slate-900 p-4 shadow-sm flex flex-col justify-between hover:shadow transition">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 flex items-center gap-1.5">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-rose-50 dark:bg-rose-950/60 text-rose-600 text-xs">💰</span>
                            Total Expense
                        </span>
                        <!-- In-Card Time Preset Selector -->
                        <div class="relative">
                            @php
                                $curPeriod = $period ?? request('period', 'all');
                            @endphp
                            <select onchange="window.location.href = this.value" class="text-[10px] font-bold py-1 px-2 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 focus:ring-1 focus:ring-rose-500 cursor-pointer">
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'from_date', 'to_date', 'page']), ['period' => 'all'])) }}" @selected($curPeriod === 'all' && !request('from_date'))>All Time</option>
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'from_date', 'to_date', 'page']), ['period' => 'year'])) }}" @selected($curPeriod === 'year')>This Year</option>
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'from_date', 'to_date', 'page']), ['period' => 'month'])) }}" @selected($curPeriod === 'month')>This Month</option>
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'from_date', 'to_date', 'page']), ['period' => 'week'])) }}" @selected($curPeriod === 'week')>This Week</option>
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'from_date', 'to_date', 'page']), ['period' => 'day'])) }}" @selected($curPeriod === 'day' || $curPeriod === 'today')>Today</option>
                                <option value="{{ route('expenses.index', array_merge(request()->except(['period', 'page']), ['period' => 'custom'])) }}" @selected($curPeriod === 'custom' || (request('from_date') && !in_array($curPeriod, ['year', 'month', 'week', 'day', 'all'])))>Custom Range</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-2 text-2xl font-black tracking-tight text-rose-600 dark:text-rose-400">
                        ₹{{ number_format($ownedTotalAmount ?? $totalAmount, 2) }}
                    </div>
                    <div class="mt-1 flex items-center justify-between text-[11px] text-slate-400">
                        <span>Personal Out-of-Pocket</span>
                        <span class="font-semibold text-rose-500 capitalize">{{ $curPeriod === 'all' ? 'All Records' : $curPeriod }} scope</span>
                    </div>
                    @if($closedInScopeCount > 0 && request('closure') !== 'closed')
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-1.5 rounded-lg bg-slate-50 px-2 py-1 text-[11px] text-slate-500 dark:bg-slate-800/60">
                            @if($includeClosedInTotal)
                                <span>🔒 Includes ₹{{ number_format($closedInScopeAmount, 2) }} settled ({{ $closedInScopeCount }})</span>
                                <a href="{{ route('expenses.index', request()->except(['include_closed', 'page'])) }}" class="font-bold text-indigo-600 hover:underline dark:text-indigo-400">Total without settled &rarr;</a>
                            @else
                                <span>🔒 Excludes ₹{{ number_format($closedInScopeAmount, 2) }} settled ({{ $closedInScopeCount }})</span>
                                <a href="{{ route('expenses.index', array_merge(request()->except('page'), ['include_closed' => 1])) }}" class="font-bold text-indigo-600 hover:underline dark:text-indigo-400">Total with settled: ₹{{ number_format($ownedTotalAmount + $closedInScopeAmount, 2) }} &rarr;</a>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="mt-3 pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ $totalCount }} transaction(s)</span>
                    <a href="{{ route('expenses.breakdown') }}" class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline flex items-center gap-1">
                        <span>📊</span> Month Breakdown &rarr;
                    </a>
                </div>
            </div>

            <!-- Card 2: Expense by Payment Method -->
            <div class="rounded-2xl border border-sky-100 dark:border-sky-950/40 bg-white dark:bg-slate-900 p-4 shadow-sm flex flex-col justify-between hover:shadow transition">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 flex items-center gap-1.5">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-sky-50 dark:bg-sky-950/60 text-sky-600 text-xs">💳</span>
                            Expense by Payment
                        </span>
                        <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-0.5 rounded-lg text-[10px] font-bold">
                            <button type="button" id="pay-btn-owned" onclick="switchPaymentCardTab('owned')" class="px-2 py-0.5 rounded-md bg-white dark:bg-slate-700 text-sky-600 dark:text-sky-300 shadow-xs cursor-pointer">Done by me</button>
                            <button type="button" id="pay-btn-non-owned" onclick="switchPaymentCardTab('non_owned')" class="px-2 py-0.5 rounded-md text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 cursor-pointer">Non-owned</button>
                        </div>
                    </div>

                    <!-- 1. Done by Me (Owned) List -->
                    <div id="payment-card-owned" class="mt-2 space-y-1.5 max-h-24 overflow-y-auto pr-1">
                        @php $ownedCount = 0; @endphp
                        @foreach($expensesByPayment as $method => $data)
                            @php
                                $owned = is_array($data) ? ($data['owned'] ?? 0) : $data;
                            @endphp
                            @if($owned > 0)
                                @php $ownedCount++; @endphp
                                <div class="flex items-center justify-between text-xs py-1 border-b border-slate-50 dark:border-slate-800/40 last:border-b-0">
                                    <span class="inline-flex items-center gap-1.5 font-medium text-slate-700 dark:text-slate-300">
                                        @if(stripos($method, 'upi') !== false)
                                            <span class="text-xs">⚡</span> <span class="font-semibold">UPI</span>
                                        @elseif(stripos($method, 'cash') !== false || stripos($method, 'money') !== false)
                                            <span class="text-xs">💵</span> <span>Cash / Money</span>
                                        @elseif(stripos($method, 'card') !== false)
                                            <span class="text-xs">💳</span> <span>Card</span>
                                        @elseif(stripos($method, 'split') !== false)
                                            <span class="text-xs">🔄</span> <span>Split Contribution</span>
                                        @else
                                            <span class="text-xs">🏦</span> <span>{{ $method }}</span>
                                        @endif
                                    </span>
                                    <span class="font-bold text-slate-900 dark:text-white">₹{{ number_format($owned, 2) }}</span>
                                </div>
                            @endif
                        @endforeach
                        @if($ownedCount === 0)
                            <div class="text-[11px] text-slate-400 py-1">No self-paid expenses found</div>
                        @endif
                    </div>

                    <!-- 2. Non-Owned (Friend-Paid / Split) List -->
                    <div id="payment-card-non-owned" class="hidden mt-2 space-y-1.5 max-h-24 overflow-y-auto pr-1">
                        @php $friendCount = 0; @endphp
                        @foreach($expensesByPayment as $method => $data)
                            @php
                                $friend = is_array($data) ? ($data['friend'] ?? 0) : 0;
                            @endphp
                            @if($friend > 0)
                                @php $friendCount++; @endphp
                                <div class="flex items-center justify-between text-xs py-1 border-b border-slate-50 dark:border-slate-800/40 last:border-b-0">
                                    <span class="inline-flex items-center gap-1.5 font-medium text-slate-700 dark:text-slate-300">
                                        <span class="text-xs">👥</span> <span>{{ $method }}</span>
                                    </span>
                                    <span class="font-bold text-indigo-600 dark:text-indigo-400">₹{{ number_format($friend, 2) }}</span>
                                </div>
                            @endif
                        @endforeach
                        @if($friendCount === 0 && ($totalFriendPaid ?? 0) > 0)
                            @foreach($friendPaidBreakdown as $fName => $fAmt)
                                <div class="flex items-center justify-between text-xs py-1 border-b border-slate-50 dark:border-slate-800/40 last:border-b-0">
                                    <span class="inline-flex items-center gap-1.5 font-medium text-slate-700 dark:text-slate-300">
                                        <span class="text-xs">👤</span> <span>{{ $fName }} (Split)</span>
                                    </span>
                                    <span class="font-bold text-indigo-600 dark:text-indigo-400">₹{{ number_format($fAmt, 2) }}</span>
                                </div>
                            @endforeach
                        @elseif($friendCount === 0)
                            <div class="text-[11px] text-slate-400 py-1">No non-owned friend expenses</div>
                        @endif
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] text-slate-500">
                    <span id="payment-card-stat">Self: ₹{{ number_format($ownedTotalAmount ?? $totalAmount, 2) }}</span>
                    <span class="text-[10px] text-sky-600 font-semibold cursor-pointer" onclick="togglePaymentCardTabDirect()">⇄ Switch View</span>
                </div>
            </div>

            <!-- Card 3: Friend Split Reference (Isolated Non-Owned) -->
            <div class="rounded-2xl border border-indigo-100 dark:border-indigo-950/40 bg-white dark:bg-slate-900 p-4 shadow-sm flex flex-col justify-between hover:shadow transition">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 flex items-center gap-1.5">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 text-xs">👥</span>
                            Friend Splits Reference
                        </span>
                        <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400">Separate Tracker</span>
                    </div>
                    <div class="mt-1 flex items-baseline justify-between">
                        <span class="text-[11px] text-slate-500">Friend contributions:</span>
                        <span class="text-base font-black text-indigo-600 dark:text-indigo-400">₹{{ number_format($totalFriendPaid, 2) }}</span>
                    </div>
                    <div class="mt-1 space-y-1 max-h-16 overflow-y-auto pr-1">
                        @forelse($friendPaidBreakdown as $friendName => $paidAmount)
                            <div class="flex items-center justify-between text-xs py-0.5 border-b border-slate-50 dark:border-slate-800/40 last:border-b-0">
                                <span class="inline-flex items-center gap-1 text-slate-700 dark:text-slate-300 font-medium truncate max-w-[130px]" title="{{ $friendName }}">
                                    <span class="text-[11px]">👤</span> {{ $friendName }}
                                </span>
                                <span class="font-bold text-indigo-600 dark:text-indigo-400 whitespace-nowrap">
                                    ₹{{ number_format($paidAmount, 2) }}
                                </span>
                            </div>
                        @empty
                            <div class="text-[11px] text-slate-400 py-2">No friend contributions recorded.</div>
                        @endforelse
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] text-slate-500">
                    <span class="text-[10px] text-slate-400">Not deducted from your spend</span>
                    <a href="{{ route('friends.index') }}" class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                        Friends & Debts &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- Active vs Archived Navigation Tabs -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-2">
            <div class="scroll-tabs [&>*]:shrink-0">
                <a href="{{ route('expenses.index', array_merge(request()->except(['page', 'status']), ['status' => 'active'])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ ($status ?? 'active') === 'active' ? 'bg-sky-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>💸 Active Expenses</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ ($status ?? 'active') === 'active' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">{{ $activeCount }}</span>
                </a>
                <a href="{{ route('expenses.index', array_merge(request()->except(['page', 'status']), ['status' => 'archived'])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ ($status ?? 'active') === 'archived' ? 'bg-amber-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>📁 Archived / Historical</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ ($status ?? 'active') === 'archived' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">{{ $archivedCount }}</span>
                </a>
                <a href="{{ route('expenses.index', request()->boolean('unlogged_only') ? request()->except(['page', 'unlogged_only']) : array_merge(request()->except('page'), ['unlogged_only' => 1])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ request()->boolean('unlogged_only') ? 'bg-violet-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>🕰️ Unlogged</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ request()->boolean('unlogged_only') ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">{{ $unloggedCount }} · ₹{{ number_format($unloggedTotal, 0) }}</span>
                </a>
                <select onchange="window.location.href = this.value" aria-label="Open or settled expenses" class="text-xs font-bold py-2 px-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 cursor-pointer">
                    <option value="{{ route('expenses.index', request()->except(['page', 'closure'])) }}" @selected(! request('closure'))>Open & settled</option>
                    <option value="{{ route('expenses.index', array_merge(request()->except('page'), ['closure' => 'open'])) }}" @selected(request('closure') === 'open')>Open only</option>
                    <option value="{{ route('expenses.index', array_merge(request()->except('page'), ['closure' => 'closed'])) }}" @selected(request('closure') === 'closed')>Settled only ({{ $closedCount }})</option>
                </select>
            </div>
            @if(($status ?? 'active') === 'archived')
                <div class="flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/40 px-3 py-1.5 rounded-xl border border-amber-200 dark:border-amber-900">
                    <span>ℹ️</span> <span>Historical Archive: Excluded from active statements. You can restore or delete items permanently.</span>
                </div>
            @endif
        </div>

        <!-- Filter Bar with Explicit Search & Reset -->
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-sky-100 dark:border-slate-800 shadow-sm">
            <form action="{{ route('expenses.index') }}" method="GET" class="space-y-3 text-xs">
                <input type="hidden" name="status" value="{{ $status ?? 'active' }}">
                @if(request()->boolean('unlogged_only'))
                    <input type="hidden" name="unlogged_only" value="1">
                @endif
                @if(request('closure'))
                    <input type="hidden" name="closure" value="{{ request('closure') }}">
                @endif
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1">Category</label>
                        <select name="category_id" aria-label="Category" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Categories</option>
                            <x-category-options :categories="$categories" :selected="request('category_id')" />
                            <option value="none" @selected(request('category_id') === 'none')>No category</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Method</label>
                        <select name="payment_method" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Methods</option>
                            @foreach($paymentMethods as $m)
                                <option value="{{ $m }}" {{ request('payment_method') == $m ? 'selected' : '' }}>{{ $m }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">From Date</label>
                        <input type="date" name="from_date" value="{{ request('from_date') }}" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">To Date</label>
                        <input type="date" name="to_date" value="{{ request('to_date') }}" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <input type="search" name="search" value="{{ request('search') }}" maxlength="255" placeholder="Search a description" aria-label="Search a description" class="min-w-0 basis-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 sm:mr-auto sm:basis-72">
                    <a href="{{ route('expenses.index', ['status' => $status ?? 'active']) }}" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-semibold transition">
                        🔄 Reset
                    </a>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold transition shadow-sm cursor-pointer">
                        🔍 Search / Filter
                    </button>
                </div>
            </form>
        </div>

        <x-category-tabs :tabs="$tabs" route="expenses.index" />

        @if($friendsInResults->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-slate-600">Balance now:</span>
                @foreach($friendsInResults as $person)
                    <a href="{{ route('friends.show', $person['friend']) }}" class="rounded-full border border-slate-200 bg-white px-3 py-1 font-semibold text-slate-800 hover:bg-slate-50">{{ $person['friend']->name }}
                        <span class="{{ $person['net'] > 0 ? 'text-emerald-700' : ($person['net'] < 0 ? 'text-rose-700' : 'text-slate-500') }}">{{ $person['net'] > 0 ? 'owes me' : ($person['net'] < 0 ? 'I owe' : 'settled') }}{{ $person['net'] != 0 ? ' ₹'.number_format(abs($person['net']), 2) : '' }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        <!-- Expenses Table / List -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-clip">
            <x-bulk-bar type="normal" :status="$status ?? 'active'" :result-count="$expenses->total()" :result-total="$bulkTotal"
                :categories="$categories" :personal-categories="$personalCategories" :groups="$expenseGroups" />
            @if($expenses->isEmpty())
                <div class="text-center py-16 text-slate-400 text-xs">
                    <span class="text-3xl block mb-2">💸</span>
                    No expense records found.
                </div>
            @else
                <div class="sm:overflow-x-auto">
                    <table class="xr w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200/80 dark:border-slate-800">
                            <tr>
                                <th class="py-3.5 px-4"><input type="checkbox" class="bulk-check" data-bulk-all aria-label="Select every row on this page"></th>
                                <th class="py-3.5 px-4">Date</th>
                                <th class="py-3.5 px-4">Description</th>
                                <th class="py-3.5 px-4">Category</th>
                                <th class="py-3.5 px-4">Amount</th>
                                <th class="py-3.5 px-4">Method</th>
                                <th class="py-3.5 px-4">Paid By</th>
                                <th class="py-3.5 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @php $shownGroupIds = []; @endphp
                            @foreach($expenses as $exp)
                                @php
                                    // The Archived tab lists every row by itself, so each can be restored.
                                    // A group on the Active tab shows only its active expenses.
                                    $isArchivedTab = ($status ?? 'active') === 'archived';
                                    $groupMembers = ! $isArchivedTab && $exp->expenseGroup ? $exp->expenseGroup->expenses->reject(fn ($item) => $item->is_archived)->values() : collect();
                                    $isGroup = $groupMembers->count() > 1;
                                    if ($isGroup && in_array($exp->expenseGroup->id, $shownGroupIds, true)) {
                                        continue;
                                    }
                                    $groupExpenses = $isGroup ? $groupMembers : collect([$exp]);
                                    if ($isGroup) {
                                        $shownGroupIds[] = $exp->expenseGroup->id;
                                    }
                                    $displayExpense = $groupExpenses->first();
                                    $displayDate = $groupExpenses->sortByDesc('date')->first()->date;
                                    $displayAmount = $groupExpenses->sum(fn ($item) => $item->totalAmount());
                                    $displayMethods = $groupExpenses->pluck('payment_method')->unique()->implode(' + ');
                                    $displayPaidBy = $groupExpenses->pluck('paid_by')->unique()->implode(' + ');
                                    $friendsPaid = $groupExpenses->sum(fn ($item) => $item->totalPaidByFriends());
                                    $myPaid = $groupExpenses->sum(fn ($item) => $item->myShareAmount());
                                    $displayBreakdown = $isGroup
                                        ? $groupExpenses->groupBy('payment_method')->map(function ($items, $method) {
                                            $change = $items->sum(fn ($item) => $item->changeCameBackTheSameWay() ? $item->changeReceived() : 0);

                                            return $method.' ₹'.number_format($items->sum(fn ($item) => $item->totalAmount()), 2)
                                                .($change > 0 ? ' (gave ₹'.number_format($items->sum(fn ($item) => $item->totalAmount()) + $change, 2).')' : '');
                                        })->implode(' · ')
                                        : null;
                                    $isEditable = $displayExpense->isEditableByUser();
                                @endphp
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/40 transition">
                                    <td class="xr-check py-3 px-4">
                                        @if($isGroup)
                                            <div class="flex items-center gap-2 whitespace-nowrap">
                                                <input type="checkbox" class="bulk-check" data-bulk-group="{{ $exp->expenseGroup->id }}" aria-label="Select every expense in {{ $exp->expenseGroup->name }}">
                                                <button type="button" class="inline-flex h-6 w-6 items-center justify-center rounded-full border border-sky-200 bg-sky-50 text-sm font-bold leading-none text-sky-700 transition hover:bg-sky-100 cursor-pointer" aria-label="Show individual expenses" aria-expanded="false" onclick="toggleExpenseGroup('{{ $exp->expenseGroup->id }}', this)">›</button>
                                                <span class="hidden text-xs font-bold text-sky-700 sm:inline">{{ $groupExpenses->count() }} entries</span>
                                            </div>
                                        @else
                                            <input type="checkbox" class="bulk-check" data-bulk-row value="{{ $exp->id }}" data-amount="{{ $exp->totalAmount() }}" aria-label="Select {{ $exp->description }}">
                                        @endif
                                    </td>
                                    <td class="xr-date py-3 px-4 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                        {{ $displayDate->format('d M Y') }}
                                        <span class="block text-[10px] text-slate-400">{{ $displayExpense->time }}</span>
                                    </td>
                                    <td class="xr-desc py-3 px-4 font-semibold text-slate-900 dark:text-white">
                                        <a href="{{ route('expenses.show', $displayExpense) }}" class="font-semibold text-slate-900 dark:text-white hover:underline">{{ $isGroup ? $exp->expenseGroup->name : $exp->description }}</a>
                                        @if(!$isGroup && $exp->is_approximate)<x-approx-badge />@endif
                                        @if($isArchivedTab && $exp->trashed())
                                            <span class="ml-1 inline-flex items-center rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">Deleted</span>
                                        @endif
                                        @if(!$isGroup && $exp->is_closed)
                                            <span class="ml-1 inline-flex items-center gap-1 rounded-full bg-slate-800 px-2 py-0.5 text-[10px] font-bold text-white" title="{{ $exp->closed_reason === 'debt_closed' ? 'Settled automatically because its debt was closed' : 'Settled' }}{{ $exp->closed_at ? ' on '.$exp->closed_at->format('d M Y') : '' }}">🔒 Settled{{ $exp->closed_reason === 'debt_closed' ? ' (debt closed)' : '' }}</span>
                                        @endif
                                        @if(!$isGroup && $exp->is_unlogged)
                                            <span class="ml-1 inline-flex items-center rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-bold text-violet-700">🕰️ Unlogged</span>
                                        @endif
                                        @if(!$isGroup && $exp->parent)
                                            <span class="block text-[10px] font-normal text-slate-400">Sub-expense under: {{ $exp->parent->description }}</span>
                                        @endif
                                        @if($isGroup)
                                            <span class="mt-1 block text-xs font-normal text-slate-500">{{ $groupExpenses->count() }} transactions · {{ $displayMethods }}</span>
                                        @elseif($exp->receipt_image || $exp->attachments->isNotEmpty())
                                            <x-image-gallery-button class="ml-1" :urls="$exp->imageUrls()" :title="'Receipt: '.$exp->description" :subtitle="'₹'.number_format($exp->amount, 2).' · '.$exp->date?->format('d M Y')" />
                                        @endif
                                        @if(!$isGroup && $exp->friendSplits->isNotEmpty())
                                            <span class="block text-[10px] font-medium text-indigo-600 dark:text-indigo-400">
                                                👥 Split: {{ $exp->friendSplits->map(fn ($s) => ($s->friend?->name ?? 'Friend') . ' (share ₹' . number_format($s->friend_share, 2) . ($s->paid_by_friend_amount > 0 ? ', paid ₹' . number_format($s->paid_by_friend_amount, 2) . ($s->payment_method ? ' via ' . $s->payment_method : '') : '') . ')')->implode(', ') }}
                                            </span>
                                        @elseif(!$isGroup && $exp->friendSplit)
                                            <span class="block text-[10px] font-medium text-indigo-600 dark:text-indigo-400">
                                                👥 Split with {{ $exp->friendSplit->friend?->name }} (share ₹{{ number_format($exp->friendSplit->friend_share, 2) }}{{ $exp->friendSplit->paid_by_friend_amount > 0 ? ', paid ₹' . number_format($exp->friendSplit->paid_by_friend_amount, 2) . ($exp->friendSplit->payment_method ? ' via ' . $exp->friendSplit->payment_method : '') : '' }})
                                            </span>
                                        @endif
                                        @if(!$isGroup && $exp->notes)
                                            <span class="block text-[10px] text-slate-400 font-normal">{{ $exp->notes }}</span>
                                        @endif
                                    </td>
                                    <td class="xr-cat py-3 px-4">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                            {{ $displayExpense->category?->label ?? 'No category' }}
                                        </span>
                                    </td>
                                    <td class="xr-amount py-3 px-4 font-bold text-rose-600 dark:text-rose-400 text-sm whitespace-nowrap">
                                        @if($isGroup)
                                            ₹{{ number_format($myPaid, 2) }} <span class="block text-[10px] font-normal text-slate-400">your spend</span>
                                        @elseif($friendsPaid > 0)
                                            ₹{{ number_format($myPaid, 2) }}
                                        @else
                                            ₹{{ number_format($displayAmount, 2) }}
                                        @endif
                                        <x-money-back-note :records="$groupExpenses" />
                                    </td>
                                    <td class="xr-method py-3 px-4 text-slate-600 dark:text-slate-400">
                                        @if($isGroup)
                                            <div class="flex flex-wrap gap-1.5">@foreach(explode(' + ', $displayMethods) as $method)<span class="rounded-full bg-slate-100 dark:bg-slate-800 px-2 py-1 text-[10px] font-semibold">{{ $method }}</span>@endforeach</div>
                                        @else
                                            {{ $displayMethods }}
                                        @endif
                                    </td>
                                    <td class="xr-who py-3 px-4 text-slate-600 dark:text-slate-400">
                                        @if($isGroup)
                                            <span class="block font-semibold text-emerald-700 dark:text-emerald-400">You ₹{{ number_format($myPaid, 2) }}</span>
                                            @if($friendsPaid > 0)<span class="block text-[10px] text-indigo-600 dark:text-indigo-400">Friends ₹{{ number_format($friendsPaid, 2) }}</span>@endif
                                        @else
                                            {{ $displayPaidBy }}
                                        @endif
                                    </td>
                                    <td class="xr-act py-3 px-4 text-right whitespace-nowrap">
                                        @if($isGroup)
                                            <x-row-actions :title="$exp->expenseGroup->name">
                                                <x-action-item onclick="toggleExpenseGroup('{{ $exp->expenseGroup->id }}', this)" note="Show or hide the entries">Details</x-action-item>
                                                <x-action-item onclick="openAddExpensesToGroupModal('{{ $exp->expenseGroup->id }}', {{ Js::from($exp->expenseGroup->name) }})">Add to group</x-action-item>
                                                <x-action-item onclick="openGroupNameModal('{{ $exp->expenseGroup->id }}', {{ Js::from($exp->expenseGroup->name) }})">Rename</x-action-item>
                                                @if(($status ?? 'active') === 'active')
                                                    <x-action-item :action="route('expense-groups.destroy', $exp->expenseGroup)" method="DELETE" danger :ask="[
                                                        'title' => 'Ungroup these expenses?', 'message' => 'They become separate rows again. No expense is deleted.', 'field' => 'confirmed',
                                                        'choices' => [['value' => '1', 'label' => 'Ungroup', 'detail' => $groupExpenses->count().' entries', 'tone' => 'neutral']],
                                                    ]">Ungroup</x-action-item>
                                                @endif
                                            </x-row-actions>
                                        @elseif(($status ?? 'active') === 'archived')
                                            <x-row-actions :title="$exp->description">
                                                <x-action-item :action="route('expenses.restore', $exp)">Restore</x-action-item>
                                                <x-action-item danger onclick="openExpenseDeleteModal({{ $exp->id }}, {{ Js::from($exp->description) }}, {{ $exp->totalAmount() }}, {{ Js::from($displayDate->format('d M Y')) }}, true)">Delete</x-action-item>
                                            </x-row-actions>
                                        @elseif($exp->is_approximate)
                                            <x-row-actions :title="$exp->description">
                                                <x-action-item :href="route('approximations.index')" note="Edit, delete or make it real">Open in Approximation</x-action-item>
                                            </x-row-actions>
                                        @else
                                            <x-row-actions :title="$exp->description">
                                                <x-action-item :action="route($exp->is_closed ? 'expenses.reopen' : 'expenses.close', $exp)">{{ $exp->is_closed ? 'Reopen' : 'Settle' }}</x-action-item>
                                                @if($isEditable)
                                                <x-action-item :href="route('expenses.create', ['from' => $exp->id])" note="Opens the form filled in">Duplicate</x-action-item>
                                                <x-action-item :href="route('expenses.edit', $exp)">Edit</x-action-item>
                                                @isset($recurringLinks[$exp->id])
                                                    <x-action-item :href="$recurringLinks[$exp->id]['url']" :note="$recurringLinks[$exp->id]['note']">{{ $recurringLinks[$exp->id]['label'] }}</x-action-item>
                                                @endisset
                                                @endif
                                                <x-action-item :href="route('expenses.show', $exp)" note="Change, refund, paid back">Money back</x-action-item>
                                                @if($isEditable)
                                                <x-action-item :action="route('expenses.archive', $exp)" note="Keeps it, out of the totals">Archive</x-action-item>
                                                <x-action-item danger onclick="openExpenseDeleteModal({{ $exp->id }}, {{ Js::from($exp->description) }}, {{ $exp->totalAmount() }}, {{ Js::from($displayDate->format('d M Y')) }}, false)">Delete</x-action-item>
                                                @endif
                                            </x-row-actions>
                                            @unless($isEditable)
                                                <span class="block text-[11px] font-medium text-slate-400" title="Edit window expired">Locked</span>
                                            @endunless
                                        @endif
                                    </td>
                                </tr>
                                @if($isGroup)
                                    <tr id="expense-group-details-{{ $exp->expenseGroup->id }}" class="hidden">
                                        <td colspan="8" class="bg-slate-50/70 dark:bg-slate-800/30 p-0 border-y border-sky-100 dark:border-slate-700">
                                            <!-- Group Summary Strip -->
                                            <div class="grid grid-cols-2 gap-3 border-b border-sky-100 dark:border-slate-700 bg-sky-50/80 dark:bg-slate-800 p-4 text-xs sm:grid-cols-4">
                                                <div><span class="block text-slate-500">Group Total</span><strong class="text-base text-slate-900 dark:text-white">₹{{ number_format($displayAmount, 2) }}</strong></div>
                                                <div><span class="block text-slate-500">Your Spend</span><strong class="text-base text-emerald-700 dark:text-emerald-400">₹{{ number_format($myPaid, 2) }}</strong></div>
                                                <div><span class="block text-slate-500">Friends Paid</span><strong class="text-base text-indigo-700 dark:text-indigo-400">₹{{ number_format($friendsPaid, 2) }}</strong></div>
                                                <div><span class="block text-slate-500">Payment Breakdown</span><strong class="text-slate-800 dark:text-slate-200">{{ $displayBreakdown }}</strong></div>
                                            </div>

                                            <!-- Nested Individual Entries Table -->
                                            <div class="p-3.5 space-y-2">
                                                <div class="flex items-center justify-between">
                                                    <span class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
                                                        <span>📋</span> Individual Entries in "{{ $exp->expenseGroup->name }}" ({{ $groupExpenses->count() }})
                                                    </span>
                                                    <div class="flex items-center gap-2">
                                                        <button type="button" onclick="openAddExpensesToGroupModal('{{ $exp->expenseGroup->id }}', @js($exp->expenseGroup->name))" class="px-2.5 py-1 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-semibold text-[11px] shadow-xs cursor-pointer flex items-center gap-1">
                                                            <span>+</span> Add Expenses
                                                        </button>
                                                        
                                                    </div>
                                                </div>
                                                <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xs sm:overflow-x-auto">
                                                    <table class="xr w-full text-left text-xs">
                                                        <thead class="bg-slate-50 dark:bg-slate-800 text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-700">
                                                            <tr>
                                                                <th class="py-2.5 px-3"><span class="sr-only">Select</span></th>
                                                                <th class="py-2.5 px-3">Date</th>
                                                                <th class="py-2.5 px-3">Description</th>
                                                                <th class="py-2.5 px-3">Category</th>
                                                                <th class="py-2.5 px-3">Amount</th>
                                                                <th class="py-2.5 px-3">Method</th>
                                                                <th class="py-2.5 px-3">Paid By</th>
                                                                <th class="py-2.5 px-3 text-right">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                            @foreach($groupExpenses as $child)
                                                                @php
                                                                    $childFriendsPaid = $child->totalPaidByFriends();
                                                                    $childMyPaid = $child->myShareAmount();
                                                                @endphp
                                                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                                                    <td class="xr-check py-2 px-3">
                                                                        <input type="checkbox" class="bulk-check" data-bulk-row data-group="{{ $exp->expenseGroup->id }}" value="{{ $child->id }}" data-amount="{{ $child->totalAmount() }}" aria-label="Select {{ $child->description ?: 'this expense' }}">
                                                                    </td>
                                                                    <td class="xr-date py-2 px-3 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                                                        {{ $child->date->format('d M Y') }}
                                                                        @if($child->time)<span class="block text-[10px] text-slate-400">{{ $child->time }}</span>@endif
                                                                    </td>
                                                                    <td class="xr-desc py-2 px-3 font-medium text-slate-900 dark:text-white">
                                                                        {{ $child->description }}
                                                                        <x-image-gallery-button class="ml-1" :urls="$child->imageUrls()" :title="'Receipt: '.$child->description" :subtitle="'₹'.number_format($child->amount, 2).' · '.$child->date?->format('d M Y')" />
                                                                        @if($child->notes)<span class="block text-[10px] text-slate-400">{{ $child->notes }}</span>@endif
                                                                        @if($child->friendSplits->isNotEmpty())
                                                                            <span class="block text-[10px] text-indigo-600 dark:text-indigo-400">
                                                                                Split: {{ $child->friendSplits->map(fn ($s) => ($s->friend?->name ?? 'Friend') . ' (₹' . number_format($s->friend_share, 2) . ')')->implode(', ') }}
                                                                            </span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="xr-cat py-2 px-3 whitespace-nowrap">
                                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                                            {{ $child->category?->label ?? 'No category' }}
                                                                        </span>
                                                                    </td>
                                                                    <td class="xr-amount py-2 px-3 font-bold text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                                                        ₹{{ number_format($childMyPaid, 2) }}
                                                                    </td>
                                                                    <td class="xr-method py-2 px-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                                                        {{ $child->payment_method ?: 'Cash' }}
                                                                    </td>
                                                                    <td class="xr-who py-2 px-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                                                        {{ $child->paid_by ?: 'Me' }}
                                                                    </td>
                                                                    <td class="xr-act py-2 px-3 text-right whitespace-nowrap space-x-2">
                                                                        <x-row-actions :title="$child->description">
                                                                            <x-action-item :href="route('expenses.create', ['from' => $child->id])" note="Opens the form filled in">Duplicate</x-action-item>
                                                                            <x-action-item :href="route('expenses.edit', $child)">Edit</x-action-item>
                                                                            @isset($recurringLinks[$child->id])
                                                                                <x-action-item :href="$recurringLinks[$child->id]['url']" :note="$recurringLinks[$child->id]['note']">{{ $recurringLinks[$child->id]['label'] }}</x-action-item>
                                                                            @endisset
                                                                            <x-action-item :href="route('expenses.show', $child)" note="Change, refund, paid back">Money back</x-action-item>
                                                                            <x-action-item :action="route('expense-groups.expenses.detach', [$exp->expenseGroup, $child])" method="DELETE" note="Becomes its own row">Take out of group</x-action-item>
                                                                            <x-action-item danger onclick="openExpenseDeleteModal({{ $child->id }}, {{ Js::from($child->description) }}, {{ $child->totalAmount() }}, {{ Js::from($child->date->format('d M Y')) }}, {{ $child->is_archived ? 'true' : 'false' }})">Delete</x-action-item>
                                                                        </x-row-actions>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                    {{ $expenses->links() }}
                </div>
            @endif
        </div>

        <!-- EDIT GROUP NAME MODAL -->
        <div id="group-name-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4" onclick="if(event.target === this) closeGroupNameModal()">
            <div class="w-full max-w-sm rounded-3xl bg-white dark:bg-slate-900 p-5 shadow-2xl border border-slate-200 dark:border-slate-800" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Edit group name</h2>
                    <button type="button" onclick="closeGroupNameModal()" class="text-xl text-slate-400 hover:text-slate-600 cursor-pointer" aria-label="Close">&times;</button>
                </div>
                <form id="group-name-form" action="" method="POST" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    <input id="group-name-input" type="text" name="name" required maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-900 dark:text-white">
                    <button type="submit" class="w-full rounded-xl bg-sky-600 py-2.5 text-sm font-semibold text-white hover:bg-sky-700 cursor-pointer">Save group name</button>
                </form>
            </div>
        </div>

        <!-- ADD EXPENSES TO EXISTING GROUP MODAL (PULLS ACROSS ALL PAGES) -->
        <div id="add-to-group-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4" onclick="if(event.target === this) closeAddExpensesToGroupModal()">
            <div class="w-full max-w-lg rounded-3xl bg-white dark:bg-slate-900 p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4 max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="font-bold text-base text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span>➕</span> Add Expenses to Group
                        </h3>
                        <p id="add-to-group-sub" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
                    </div>
                    <button type="button" onclick="closeAddExpensesToGroupModal()" class="text-2xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">&times;</button>
                </div>

                <!-- Instant Search across all pages -->
                <div class="relative">
                    <input type="text" id="add-group-search-input" oninput="debounceFetchGroupExpenses()" placeholder="Search unassigned expenses across all pages by name, date, category, amount..." class="w-full text-xs px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-sky-500">
                </div>

                <!-- Form submitting to expense-groups.expenses.attach -->
                <form id="add-to-group-form" action="" method="POST" class="flex-1 overflow-hidden flex flex-col space-y-3">
                    @csrf
                    <div id="add-group-items-list" class="flex-1 overflow-y-auto space-y-2 pr-1 min-h-[220px] max-h-[360px]">
                        <div class="py-10 text-center text-slate-400 text-xs">Loading available unassigned expenses...</div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <span id="add-group-selected-count" class="text-xs font-semibold text-slate-500">0 selected</span>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="closeAddExpensesToGroupModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer">Cancel</button>
                            <button type="submit" id="add-group-submit-btn" disabled class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 disabled:opacity-50 text-white font-semibold text-xs transition cursor-pointer">Add to Group</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- 3-BUTTON DELETE / ARCHIVE CONFIRMATION MODAL -->
        <div id="expense-action-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4" onclick="if(event.target === this) closeExpenseActionModal()">
            <div class="w-full max-w-md rounded-3xl bg-white dark:bg-slate-900 p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-2xl" id="action-modal-icon">⚠️</span>
                        <h3 id="action-modal-title" class="font-bold text-base text-slate-900 dark:text-white">Delete or Archive Expense</h3>
                    </div>
                    <button type="button" onclick="closeExpenseActionModal()" class="text-2xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">&times;</button>
                </div>

                <div class="p-3.5 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700/60 space-y-1.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400">Expense:</span>
                        <span id="action-modal-desc" class="font-bold text-slate-900 dark:text-white truncate max-w-[220px]"></span>
                    </div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400">Amount & Date:</span>
                        <span class="font-bold text-rose-600 dark:text-rose-400"><span id="action-modal-amount"></span> · <span id="action-modal-date" class="text-slate-500 font-normal"></span></span>
                    </div>
                </div>

                <p id="action-modal-help" class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                    Both move it to <strong>Archive/Historical</strong>, where it can be restored.
                </p>

                <!-- 3 Action Buttons -->
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-end gap-2.5">
                    <button type="button" onclick="closeExpenseActionModal()" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer transition">
                        Cancel
                    </button>

                    <!-- Archive Form -->
                    <form id="action-archive-form" action="" method="POST" class="w-full sm:w-auto">
                        @csrf
                        <button type="submit" id="action-archive-btn" class="w-full px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5">
                            <span>📁</span> <span>Archive</span>
                        </button>
                    </form>

                    <!-- Permanent Delete Form -->
                    <form id="action-delete-form" action="" method="POST" class="w-full sm:w-auto">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5">
                            <span>🗑️</span> <span id="action-delete-label">Delete</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- CALCULATE EXPENSE BY CATEGORY MODAL (PURE VANILLA JS AJAX) -->
        <div id="calc-category-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto" onclick="if(event.target === this) closeCalcModal()">
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 sm:p-7 max-w-lg w-full border border-slate-200 dark:border-slate-800 shadow-2xl space-y-5 my-8" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl">🧮</span>
                        <h3 class="font-bold text-base text-slate-900 dark:text-white">Calculate Expenses by Category</h3>
                    </div>
                    <button type="button" onclick="closeCalcModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-2xl font-bold cursor-pointer">&times;</button>
                </div>

                <!-- Parameters Controls -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-purple-50/60 dark:bg-slate-800/50 p-4 rounded-2xl border border-purple-100 dark:border-slate-700">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Time Period</label>
                        <select id="calc-period-select" onchange="onCalcPeriodChange(this.value)" class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500">
                            <option value="month" selected>Month (This Month)</option>
                            <option value="day">Day (Today)</option>
                            <option value="week">Weekly</option>
                            <option value="year">Yearly</option>
                            <option value="custom">Custom Period</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Category Filter</label>
                        <select id="calc-category-select" onchange="fetchCategoryCalc()" class="w-full text-xs px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500">
                            <option value="all">All Categories</option>
                            <x-category-options :categories="$categories" />
                        </select>
                    </div>

                    <div id="calc-custom-dates-box" class="hidden col-span-1 sm:col-span-2 grid grid-cols-2 gap-2 pt-2 border-t border-purple-200/60 dark:border-slate-700">
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Start Date</label>
                            <input type="date" id="calc-from-date" onchange="fetchCategoryCalc()" class="w-full text-xs px-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">End Date</label>
                            <input type="date" id="calc-to-date" onchange="fetchCategoryCalc()" class="w-full text-xs px-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white">
                        </div>
                    </div>
                </div>

                <!-- Results Output Area -->
                <div class="space-y-4">
                    <div id="calc-loading" class="py-8 text-center text-slate-400 text-xs flex items-center justify-center gap-2">
                        <svg class="animate-spin h-5 w-5 text-purple-600" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span>Calculating category expenses...</span>
                    </div>

                    <div id="calc-results-container" class="hidden space-y-4">
                        <!-- Overall Banner -->
                        <div class="p-4 rounded-2xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white flex items-center justify-between shadow-md">
                            <div>
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-purple-200">Total Calculated Spend</span>
                                <span id="calc-overall-total" class="text-2xl font-black">₹0.00</span>
                            </div>
                            <div class="text-right">
                                <span id="calc-item-count" class="text-xs font-semibold block text-purple-100">0 items</span>
                                <span id="calc-period-badge" class="text-[10px] text-purple-200 capitalize">month range</span>
                            </div>
                        </div>

                        <!-- Category Breakdown List -->
                        <div id="calc-breakdown-list" class="space-y-2.5 max-h-60 overflow-y-auto pr-1"></div>
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" onclick="closeCalcModal()" class="px-5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-200 cursor-pointer">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleExpenseGroup(groupId, button) {
            const details = document.getElementById(`expense-group-details-${groupId}`);
            const isHidden = details.classList.toggle('hidden');
            const toggleButton = button.matches('button[aria-label]') ? button : button.closest('tr')?.querySelector('button[aria-label]');
            if (toggleButton) toggleButton.textContent = isHidden ? '›' : '⌄';
            button.setAttribute('aria-expanded', String(!isHidden));
        }

        function switchPaymentCardTab(tab) {
            const ownedList = document.getElementById('payment-card-owned');
            const nonOwnedList = document.getElementById('payment-card-non-owned');
            const btnOwned = document.getElementById('pay-btn-owned');
            const btnNonOwned = document.getElementById('pay-btn-non-owned');
            const stat = document.getElementById('payment-card-stat');
            
            if (!ownedList || !nonOwnedList) return;
            
            if (tab === 'owned') {
                ownedList.classList.remove('hidden');
                nonOwnedList.classList.add('hidden');
                btnOwned.className = 'px-2 py-0.5 rounded-md bg-white dark:bg-slate-700 text-sky-600 dark:text-sky-300 shadow-xs cursor-pointer font-bold';
                btnNonOwned.className = 'px-2 py-0.5 rounded-md text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 cursor-pointer';
                if (stat) stat.textContent = 'Self: ₹{{ number_format($ownedTotalAmount ?? $totalAmount, 2) }}';
            } else {
                ownedList.classList.add('hidden');
                nonOwnedList.classList.remove('hidden');
                btnNonOwned.className = 'px-2 py-0.5 rounded-md bg-white dark:bg-slate-700 text-sky-600 dark:text-sky-300 shadow-xs cursor-pointer font-bold';
                btnOwned.className = 'px-2 py-0.5 rounded-md text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 cursor-pointer';
                if (stat) stat.textContent = 'Non-owned: ₹{{ number_format($totalFriendPaid ?? 0, 2) }}';
            }
        }

        function togglePaymentCardTabDirect() {
            const ownedList = document.getElementById('payment-card-owned');
            if (ownedList) {
                switchPaymentCardTab(ownedList.classList.contains('hidden') ? 'owned' : 'non_owned');
            }
        }

        function openGroupNameModal(groupId, groupName) {
            document.getElementById('group-name-form').action = `/finance/expense-groups/${groupId}`;
            document.getElementById('group-name-input').value = groupName;
            const modal = document.getElementById('group-name-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('group-name-input').focus();
        }

        function closeGroupNameModal() {
            const modal = document.getElementById('group-name-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openExpenseDeleteModal(id, description, amount, date, isArchived) {
            document.getElementById('action-modal-desc').textContent = description || 'Expense';
            document.getElementById('action-modal-amount').textContent = '₹' + Number(amount).toFixed(2);
            document.getElementById('action-modal-date').textContent = date;
            
            const archiveBtn = document.getElementById('action-archive-btn');
            const archiveForm = document.getElementById('action-archive-form');
            const deleteForm = document.getElementById('action-delete-form');
            const helpText = document.getElementById('action-modal-help');
            const modalTitle = document.getElementById('action-modal-title');
            
            deleteForm.action = `/finance/expenses/${id}`;
            document.getElementById('action-delete-label').textContent = isArchived ? 'Delete permanently' : 'Delete';

            if (isArchived) {
                modalTitle.textContent = 'Permanently Delete Expense?';
                archiveForm.action = `/finance/expenses/${id}/restore`;
                archiveBtn.innerHTML = '<span>↩</span> <span>Restore to Active</span>';
                archiveBtn.className = 'w-full px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5';
                helpText.innerHTML = 'This expense is currently in <strong>Archived/Historical</strong>. You can restore it to active tracking or permanently delete it from the database.';
            } else {
                modalTitle.textContent = 'Delete or Archive Expense';
                archiveForm.action = `/finance/expenses/${id}/archive`;
                archiveBtn.innerHTML = '<span>📁</span> <span>Archive</span>';
                archiveBtn.className = 'w-full px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5';
                helpText.innerHTML = '<strong>Archive</strong> keeps it out of the totals. <strong>Delete</strong> takes it out of the lists too. Both can be restored from Archived/Historical.';
            }
            
            const modal = document.getElementById('expense-action-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeExpenseActionModal() {
            const modal = document.getElementById('expense-action-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        // --- Calculate by Category Modal Flow ---
        function openCalcModal() {
            document.getElementById('calc-category-modal').classList.remove('hidden');
            fetchCategoryCalc();
        }

        function closeCalcModal() {
            document.getElementById('calc-category-modal').classList.add('hidden');
        }

        function onCalcPeriodChange(period) {
            const customBox = document.getElementById('calc-custom-dates-box');
            if (period === 'custom') {
                customBox.classList.remove('hidden');
                customBox.classList.add('grid');
            } else {
                customBox.classList.add('hidden');
                customBox.classList.remove('grid');
            }
            fetchCategoryCalc();
        }

        function fetchCategoryCalc() {
            const period = document.getElementById('calc-period-select').value;
            const category = document.getElementById('calc-category-select').value;
            const fromDate = document.getElementById('calc-from-date').value;
            const toDate = document.getElementById('calc-to-date').value;

            const loading = document.getElementById('calc-loading');
            const results = document.getElementById('calc-results-container');
            loading.classList.remove('hidden');
            results.classList.add('hidden');

            let url = '{{ route('expenses.calculate-category') }}?period=' + encodeURIComponent(period) + '&category_id=' + encodeURIComponent(category);
            if (period === 'custom') {
                url += '&from_date=' + encodeURIComponent(fromDate) + '&to_date=' + encodeURIComponent(toDate);
            }

            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    loading.classList.add('hidden');
                    results.classList.remove('hidden');

                    document.getElementById('calc-overall-total').textContent = '₹' + Number(data.overall_total).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    document.getElementById('calc-item-count').textContent = data.transaction_count + ' items';
                    document.getElementById('calc-period-badge').textContent = data.period + ' range';

                    const list = document.getElementById('calc-breakdown-list');
                    list.innerHTML = '';

                    if (!data.breakdown || data.breakdown.length === 0) {
                        list.innerHTML = '<div class="py-6 text-center text-slate-400 text-xs">No expenses found for this period and category.</div>';
                        return;
                    }

                    data.breakdown.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/60 dark:border-slate-700/60 space-y-1.5';
                        div.innerHTML = `
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-slate-900 dark:text-white">${item.category}</span>
                                <span class="font-extrabold text-purple-600 dark:text-purple-400">₹${Number(item.total).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
                            </div>
                            <div class="w-full bg-slate-200 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                                <div class="h-full bg-purple-500 rounded-full transition-all" style="width: ${Math.min(100, item.percentage)}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-[10px] text-slate-400">
                                <span>${item.count} transaction(s)</span>
                                <span>${item.percentage}% of calculated</span>
                            </div>
                        `;
                        list.appendChild(div);
                    });
                })
                .catch(err => {
                    loading.classList.add('hidden');
                    results.classList.remove('hidden');
                    document.getElementById('calc-breakdown-list').innerHTML = '<div class="text-rose-500 text-xs py-4 text-center">Failed to load calculations. Please try again.</div>';
                });
        }

        let currentActiveGroupId = null;
        let groupFetchTimeout = null;

        function openAddExpensesToGroupModal(groupId, groupName) {
            currentActiveGroupId = groupId;
            document.getElementById('add-to-group-sub').textContent = 'Target Group: ' + groupName;
            document.getElementById('add-to-group-form').action = '/finance/expense-groups/' + groupId + '/expenses/attach';
            document.getElementById('add-group-search-input').value = '';
            document.getElementById('add-to-group-modal').classList.remove('hidden');
            document.getElementById('add-to-group-modal').classList.add('flex');
            fetchUnassignedGroupExpenses('');
        }

        function closeAddExpensesToGroupModal() {
            document.getElementById('add-to-group-modal').classList.add('hidden');
            document.getElementById('add-to-group-modal').classList.remove('flex');
        }

        function debounceFetchGroupExpenses() {
            clearTimeout(groupFetchTimeout);
            groupFetchTimeout = setTimeout(() => {
                const q = document.getElementById('add-group-search-input').value;
                fetchUnassignedGroupExpenses(q);
            }, 250);
        }

        function fetchUnassignedGroupExpenses(query) {
            const list = document.getElementById('add-group-items-list');
            list.innerHTML = '<div class="py-10 text-center text-slate-400 text-xs">Searching unassigned expenses...</div>';
            updateGroupSubmitState();

            fetch('{{ route('expense-groups.unassigned') }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(items => {
                if (!items || items.length === 0) {
                    list.innerHTML = '<div class="py-10 text-center text-slate-400 text-xs">No unassigned expenses found matching search.</div>';
                    return;
                }
                list.innerHTML = items.map(item => `
                    <label class="flex items-center justify-between p-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 hover:bg-sky-50/60 dark:hover:bg-slate-800 cursor-pointer transition">
                        <div class="flex items-center gap-3">
                            <input type="checkbox" name="expense_ids[]" value="${item.id}" onchange="updateGroupSubmitState()" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <div>
                                <span class="font-bold text-xs text-slate-900 dark:text-white block">${item.description}</span>
                                <div class="flex items-center gap-2 text-[10px] text-slate-500 mt-0.5">
                                    <span>${item.date}</span>
                                    <span>&bull;</span>
                                    <span>${item.category}</span>
                                    <span>&bull;</span>
                                    <span>${item.payment_method}</span>
                                </div>
                            </div>
                        </div>
                        <span class="font-extrabold text-sm text-slate-900 dark:text-white">₹${item.amount}</span>
                    </label>
                `).join('');
                updateGroupSubmitState();
            })
            .catch(err => {
                list.innerHTML = '<div class="py-8 text-center text-rose-500 text-xs">Failed to load expenses. Please try again.</div>';
            });
        }

        function updateGroupSubmitState() {
            const checked = document.querySelectorAll('#add-group-items-list input[type="checkbox"]:checked');
            const count = checked.length;
            const btn = document.getElementById('add-group-submit-btn');
            const label = document.getElementById('add-group-selected-count');
            if (btn) btn.disabled = count === 0;
            if (label) label.textContent = count + ' selected';
        }
    </script>
</x-app-layout>
