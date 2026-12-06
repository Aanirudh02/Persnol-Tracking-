<x-app-layout title="{{ $statement->title }}">
    <style>
        @media print {
            body { background: white !important; color: black !important; }
            aside, header, nav, .no-print { display: none !important; }
            main { padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
            .print-card { border: 1px solid #e2e8f0 !important; box-shadow: none !important; }
            strong, .statement-friend-paid { font-weight: 700 !important; color: #000000 !important; }
            .statement-page + .statement-page { break-before: page; }
            .statement-page, .month-summary { break-inside: avoid; }
            .overflow-x-auto { overflow: visible !important; }
        }
    </style>

    <div class="space-y-6">
        <!-- Top Toolbar -->
        <div class="flex items-center justify-between no-print">
            <a href="{{ route('statements.index', ['tab' => $statement->type]) }}" class="px-3.5 py-2 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-xl shadow-xs transition flex items-center gap-1.5">
                &larr; Back to Statements
            </a>
            <div class="flex items-center gap-2">
                @if($allowStatementDeletion)
                    <form action="{{ route('statements.destroy', $statement) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this statement? This action cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-3.5 py-2 border border-rose-200 bg-white hover:bg-rose-50 text-rose-600 font-semibold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                            <span>🗑️</span> Delete Statement
                        </button>
                    </form>
                @endif
                <button type="button" onclick="window.print()" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs rounded-xl shadow-sm transition flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print Statement
                </button>
            </div>
        </div>

        <!-- Statement Document Card -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200 shadow-sm space-y-8 print-card">
            <!-- Statement Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-6 border-b border-slate-100 gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold tracking-wider uppercase {{ $statement->isPersonal() ? 'bg-pink-50 text-pink-700 border border-pink-200' : 'bg-slate-100 text-slate-700' }}">
                            {{ ucfirst($statement->type) }} Statement
                        </span>
                        <span class="text-xs text-slate-400">Period: <strong class="text-slate-700 font-semibold uppercase">{{ $statement->period_type }}</strong></span>
                    </div>
                    <h1 class="text-2xl font-bold text-slate-900 mt-2">{{ $statement->title }}</h1>
                    <p class="text-xs text-slate-500 mt-1 flex items-center gap-1.5">
                        <span>🕒</span>
                        <span>Statement Taken: <strong class="text-slate-800 font-bold">{{ $statement->created_at->format('l, F j, Y \a\t h:i A') }}</strong></span>
                    </p>
                </div>
                <x-saved-note :text="$statement->notes" />
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 sm:text-right">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Total Statement Value</span>
                    <span class="text-2xl font-bold {{ $statement->isPersonal() ? 'text-pink-600' : 'text-slate-900' }}">
                        ₹{{ number_format($statement->total_amount, 2) }}
                    </span>
                </div>
            </div>

            <!-- Metrics Summary Row -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Line Items</span>
                    <span class="text-lg font-bold text-slate-900 mt-0.5 block">{{ $items->count() }} {{ Str::plural('transaction', $items->count()) }}</span>
                </div>
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Categories</span>
                    <span class="text-lg font-bold text-slate-900 mt-0.5 block">{{ $categoryBreakdown->count() }} {{ Str::plural('category', $categoryBreakdown->count()) }}</span>
                </div>
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                    <span class="text-[10px] uppercase font-semibold text-slate-400 block">Date Range</span>
                    <span class="text-xs font-bold text-slate-900 mt-1 block">
                        @if($statement->start_date && $statement->end_date)
                            {{ $statement->start_date->format('M j, Y') }} - {{ $statement->end_date->format('M j, Y') }}
                        @else
                            All Time Records
                        @endif
                    </span>
                </div>
            </div>

            <!-- Category Breakdown Summary -->
            @if($categoryBreakdown->isNotEmpty())
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Category Breakdown</h3>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                        @foreach($categoryBreakdown as $catName => $catData)
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-100">
                                <span class="text-xs font-semibold text-slate-700 truncate block">{{ $catName }}</span>
                                <div class="flex items-center justify-between mt-1">
                                    <span class="text-[10px] text-slate-400">{{ $catData['count'] }} {{ Str::plural('item', $catData['count']) }}</span>
                                    <span class="text-xs font-bold text-slate-900">₹{{ number_format($catData['total'], 2) }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Personal Expense Done By & Done To Summary -->
            @if($statement->isPersonal() && !empty($doneByBreakdown) && $doneByBreakdown->isNotEmpty())
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-pink-700 mb-3 flex items-center gap-1.5">
                        <span>👤</span> Done By & Done To Breakdown
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                        @foreach($doneByBreakdown as $doneByPerson => $personData)
                            <div class="p-4 rounded-2xl bg-pink-50/70 border border-pink-100">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-800">Done by: <strong class="text-pink-700 font-extrabold">{{ $doneByPerson }}</strong></span>
                                    <span class="text-[10px] px-2 py-0.5 rounded-full bg-white text-slate-500 font-semibold border border-pink-100">{{ $personData['count'] }} {{ Str::plural('item', $personData['count']) }}</span>
                                </div>
                                <div class="text-2xl font-black text-slate-900 mt-1.5">
                                    ₹{{ number_format($personData['total'], 2) }}
                                </div>
                                <div class="mt-2 pt-2 border-t border-pink-200/60 text-[11px] text-slate-600 flex items-center gap-1">
                                    <span class="font-semibold text-slate-500">Done to:</span>
                                    <span class="font-bold text-pink-700">{{ $personData['done_to'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Line Items Table -->
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Statement Line Items</h3>
                {{-- One table per printed page: a month starts a new page, every page and month has its own total --}}
                @php $totalColor = $statement->isPersonal() ? 'text-pink-600' : 'text-slate-900'; @endphp
                @forelse($printPages as $pageIndex => $page)
                    @php $monthTotal = $page['month_total']; @endphp
                    <div class="statement-page {{ $loop->first ? '' : 'mt-4' }}">
                        <p class="mb-1.5 text-[11px] font-bold text-slate-600">{{ $page['month'] }} <span class="font-normal text-slate-400">· page {{ $pageIndex + 1 }} of {{ count($printPages) }}</span></p>
                        <div class="overflow-x-auto rounded-2xl border border-slate-200">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-3 px-4">#</th>
                                        <th class="py-3 px-4">Date</th>
                                        <th class="py-3 px-4">Description</th>
                                        <th class="py-3 px-4">Category</th>
                                        <th class="py-3 px-4">Method</th>
                                        <th class="py-3 px-4 text-right">Amount</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($page['items'] as $item)
                                        @include('finance.statements._item_row', ['rowNumber' => $page['first_number'] + $loop->index])
                                    @endforeach
                                    @unless($monthTotal && $monthTotal['is_single_page'])
                                        <tr class="bg-slate-50 font-bold page-total">
                                            <td colspan="5" class="py-2.5 px-4 text-right text-xs uppercase tracking-wider text-slate-500">Page {{ $pageIndex + 1 }} total ({{ $page['items']->count() }} {{ Str::plural('item', $page['items']->count()) }})</td>
                                            <td class="py-2.5 px-4 text-right font-black text-slate-800 whitespace-nowrap">₹{{ number_format($page['page_total'], 2) }}</td>
                                        </tr>
                                    @endunless
                                    @if($monthTotal)
                                        <tr class="bg-slate-50 font-bold border-t-2 border-slate-900 month-total">
                                            <td colspan="5" class="py-2.5 px-4 text-right text-xs uppercase tracking-wider text-slate-600">{{ $monthTotal['is_single_page'] ? 'Page & month total' : 'Month total' }} · {{ $monthTotal['label'] }} ({{ $monthTotal['count'] }} {{ Str::plural('item', $monthTotal['count']) }})</td>
                                            <td class="py-2.5 px-4 text-right font-black whitespace-nowrap {{ $totalColor }}">₹{{ number_format($monthTotal['total'], 2) }}</td>
                                        </tr>
                                    @endif
                                    @if($loop->last)
                                        <tr class="bg-indigo-50 font-bold border-t-2 border-slate-900 grand-total">
                                            <td colspan="5" class="py-3 px-4 text-right text-xs uppercase tracking-wider text-slate-700">Statement total ({{ $items->count() }} {{ Str::plural('item', $items->count()) }})</td>
                                            <td class="py-3 px-4 text-right text-base font-black whitespace-nowrap {{ $totalColor }}">₹{{ number_format($itemsTotal, 2) }}</td>
                                        </tr>
                                        @if(abs($itemsTotal - (float) $statement->total_amount) >= 0.01)
                                            <tr>
                                                <td colspan="6" class="py-2 px-4 text-right text-[11px] text-slate-500">Value saved when the statement was taken: ₹{{ number_format($statement->total_amount, 2) }} (items changed since).</td>
                                            </tr>
                                        @endif
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="rounded-2xl border border-slate-200 py-8 text-center text-xs text-slate-400">No items found matching this statement criteria.</div>
                @endforelse

                {{-- Month-wise totals, then the whole statement --}}
                @if($monthTotals->count() > 1)
                    <div class="month-summary mt-6">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Month-wise totals</h3>
                        <div class="overflow-x-auto rounded-2xl border border-slate-200">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-3 px-4">Month</th>
                                        <th class="py-3 px-4 text-right">Items</th>
                                        <th class="py-3 px-4 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($monthTotals as $month)
                                        <tr class="{{ $month['is_partial'] ? 'bg-amber-50' : '' }}">
                                            <td class="py-2.5 px-4 font-semibold text-slate-800">{{ $month['label'] }}</td>
                                            <td class="py-2.5 px-4 text-right text-slate-600">{{ $month['count'] }}</td>
                                            <td class="py-2.5 px-4 text-right font-bold text-slate-900">₹{{ number_format($month['total'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="bg-indigo-50 font-bold border-t-2 border-slate-900">
                                        <td class="py-3 px-4 text-xs uppercase tracking-wider text-slate-700">Statement total</td>
                                        <td class="py-3 px-4 text-right text-slate-700">{{ $items->count() }}</td>
                                        <td class="py-3 px-4 text-right font-black {{ $totalColor }}">₹{{ number_format($itemsTotal, 2) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
