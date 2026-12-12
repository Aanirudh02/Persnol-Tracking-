<x-app-layout title="Money Received (Income)">
    <div class="space-y-6">
        <x-money-tabs active="income" />

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Money Received</h1>
                <p class="text-xs text-slate-500">Total recorded: <span class="font-bold text-emerald-600">₹{{ number_format($totalAmount, 2) }}</span></p>
            </div>
            <div class="flex items-center gap-2">
                <form method="GET" action="{{ route('income.index') }}" class="flex items-center gap-2 text-xs">
                    <input type="month" name="month" value="{{ $month ?? '' }}" onchange="this.form.submit()" class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-800 dark:text-white shadow-2xs cursor-pointer" title="Filter by month">
                    @if(request('month') || request('source'))
                        <a href="{{ route('income.index') }}" class="p-1.5 text-xs text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" title="Clear Filter">&times; Clear</a>
                    @endif
                </form>
                <a href="{{ route('income.create') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-sm flex items-center gap-1.5 self-start transition active:scale-95 cursor-pointer">
                    <span>+</span> Record Income
                </a>
            </div>
        </div>

        <nav class="flex flex-wrap items-center gap-2 text-xs" aria-label="Open or closed income">
            @foreach([null => 'All', 'open' => 'Open ('.$statusCounts['open'].')', 'closed' => 'Closed ('.$statusCounts['closed'].')'] as $statusKey => $statusLabel)
                <a href="{{ route('income.index', array_filter(array_merge(request()->except(['status', 'page']), ['status' => $statusKey ?: null]))) }}"
                   @if(($status ?? null) === ($statusKey ?: null)) aria-current="page" @endif
                   class="rounded-full border px-3 py-1 font-semibold {{ ($status ?? null) === ($statusKey ?: null) ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $statusLabel }}</a>
            @endforeach
            <span class="text-slate-400">{{ $periodDays > 0 ? 'Closes by itself after '.$periodDays.' days' : 'Auto-close is off' }} · <a href="{{ route('settings.index') }}#income" class="hover:underline">Settings</a></span>
        </nav>

        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
            @if($incomes->isEmpty())
                <div class="text-center py-16 text-slate-400 text-xs">
                    <span class="text-3xl block mb-2">💵</span>
                    No income records found.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200/80 dark:border-slate-800">
                            <tr>
                                <th class="py-3.5 px-4">Date</th>
                                <th class="py-3.5 px-4">Source</th>
                                <th class="py-3.5 px-4">Description</th>
                                <th class="py-3.5 px-4">Amount</th>
                                <th class="py-3.5 px-4">Method</th>
                                <th class="py-3.5 px-4">Allocation / Tally</th>
                                <th class="py-3.5 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($incomes as $inc)
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/40 transition">
                                    <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">{{ $inc->date->format('d M Y') }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-900 dark:text-white">
                                        {{ $inc->source }}
                                        @if($inc->keep_separate)
                                            <span class="ml-1 inline-flex rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-bold text-violet-700" title="Counts in the Daily Cash Register on its own day only; not carried to the next day">Not carried</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-slate-600 dark:text-slate-400">{{ $inc->description ?? '--' }}<x-saved-note :text="$inc->notes" /></td>
                                    <td class="py-3 px-4 font-bold text-emerald-600 dark:text-emerald-400 text-sm whitespace-nowrap">₹{{ number_format($inc->amount, 2) }}@if($inc->givenBackTotal() > 0)<span class="block text-[10px] font-semibold text-teal-700">↩ ₹{{ number_format($inc->givenBackTotal(), 2) }} given back · kept ₹{{ number_format($inc->netAmount(), 2) }}</span>@endif</td>
                                    <td class="py-3 px-4 text-slate-600 dark:text-slate-400">{{ $inc->payment_method }}</td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        @php
                                            $tallied = $inc->talliedAmount();
                                        @endphp
                                        @if($tallied > 0)
                                            <a href="{{ route('income.show', $inc) }}" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100">
                                                ₹{{ number_format($tallied, 0) }} Tallied
                                            </a>
                                        @elseif($inc->tally_mode === 'separate')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">
                                                Standalone
                                            </span>
                                        @else
                                            <a href="{{ route('income.show', $inc) }}" class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200">
                                                + Tally Expenses
                                            </a>
                                        @endif
                                        @php $closeState = $closeStates[$inc->id] ?? null; @endphp
                                        @if($closeState && $closeState['state'] === 'closed')
                                            <span class="mt-1 block w-fit rounded-full px-2 py-0.5 text-[10px] font-bold {{ $closeState['outcome'] === 'kept' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}" title="Left ₹{{ number_format($closeState['left'], 2) }}">Closed · {{ $closeState['outcome'] === 'kept' ? 'Kept' : 'Unaccounted' }}{{ $closeState['is_auto'] ? ' (auto, '.$periodDays.' days)' : '' }}</span>
                                        @elseif($closeState && $closeState['state'] === 'open' && $closeState['days_left'] !== null && $closeState['days_left'] <= 7)
                                            <span class="mt-1 block w-fit rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700">Closes itself in {{ $closeState['days_left'] }} {{ Str::plural('day', $closeState['days_left']) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap space-x-2">
                                        @if($closeState && $closeState['state'] === 'closed')
                                            <form action="{{ route('income.reopen', $inc) }}" method="POST" class="inline" @if($inc->close_adjustment_amount !== null) onsubmit="return confirm('Reopen this income? The register adjustment of ₹{{ number_format((float) $inc->close_adjustment_amount, 2) }} it added on {{ $inc->close_adjustment_date?->format('d M Y') }} will be removed.');" @endif>
                                                @csrf
                                                <button type="submit" class="text-amber-600 hover:underline font-semibold cursor-pointer">Reopen</button>
                                            </form>
                                        @elseif($closeState && $closeState['state'] === 'open')
                                            <a href="{{ route('income.show', $inc) }}#close-out" class="text-slate-700 dark:text-slate-300 hover:underline font-semibold cursor-pointer">Close…</a>
                                        @endif
                                        @if($inc->tally_mode !== 'separate' || $tallied > 0)
                                            <a href="{{ route('income.show', $inc) }}" class="text-emerald-600 hover:text-emerald-700 font-bold cursor-pointer">Tally</a>
                                        @endif
                                        <a href="{{ route('income.edit', $inc) }}" class="text-indigo-600 hover:text-indigo-500 font-semibold cursor-pointer">Edit</a>
                                        <form action="{{ route('income.destroy', $inc) }}" method="POST" class="inline" onsubmit="return confirm('Delete this income record?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-600 hover:text-rose-500 font-semibold cursor-pointer">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                    {{ $incomes->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
