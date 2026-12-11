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
                <a href="{{ route('income.create') }}" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs shadow-md shadow-emerald-600/20 flex items-center gap-1.5 self-start">
                    <span>+</span> Record Income
                </a>
            </div>
        </div>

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
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap space-x-2">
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
