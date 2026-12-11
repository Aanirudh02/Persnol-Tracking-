<x-app-layout title="Fix old entries">
    <div class="mx-auto max-w-4xl space-y-6 text-xs">
        <div>
            <a href="{{ route('settings.index') }}#old-entries" class="font-semibold text-slate-500 hover:text-indigo-600">&larr; Settings</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900 dark:text-white">↩ Fix old entries</h1>
            <p class="mt-1 text-slate-500">Money that came back used to be saved as income (for example "Change"), and money handed back as a voluntary expense. Both made income and expense totals too high. Pick what each one belongs to, check the before → after, then convert. Nothing changes until you confirm; the cash register closing must stay the same, and each fix can be undone. You can also leave them as they are.</p>
        </div>

        @if($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-3 font-semibold text-rose-800">{{ $errors->first() }}</div>
        @endif

        <section class="space-y-3">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Incomes that may be money coming back ({{ $incomes->count() }})</h2>
            @forelse($incomes as $item)
                @php $income = $item['income']; @endphp
                <form method="GET" action="{{ route('old-entries.preview') }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
                    <input type="hidden" name="income_id" value="{{ $income->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <a href="{{ route('income.show', $income) }}" class="text-sm font-bold text-slate-900 hover:text-indigo-600 dark:text-white">#{{ $income->id }} {{ $income->source }}</a>
                            <div class="text-slate-500">{{ $income->date->format('d M Y') }} · {{ $income->payment_method ?: 'Cash' }} · {{ $income->category?->name ?? 'Income' }}@if($income->description) · {{ $income->description }}@endif</div>
                        </div>
                        <div class="text-base font-black text-emerald-600">₹{{ number_format((float) $income->amount, 2) }}</div>
                    </div>
                    @if($item['targets']->isEmpty())
                        <p class="text-slate-400">No expense in the {{ 60 }} days before it to attach it to.</p>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_2fr_auto] gap-2">
                            <select name="mode" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                                @foreach([\App\Services\OldEntryFixService::MODE_CHANGE, \App\Services\OldEntryFixService::MODE_PAID_BACK, \App\Services\OldEntryFixService::MODE_REFUND] as $mode)
                                    <option value="{{ $mode }}">{{ $modeLabels[$mode] }}</option>
                                @endforeach
                            </select>
                            <select name="expense_id" required class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                                @foreach($item['targets'] as $expense)
                                    <option value="{{ $expense->id }}">{{ $expense->date->format('d M') }} · {{ $expense->description }} · {{ $expense->payment_method ?: 'Cash' }} ₹{{ number_format($expense->totalAmount(), 2) }}{{ $expense->date->isSameDay($income->date) ? ' · same day' : '' }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-xl bg-teal-600 px-3 py-2 font-bold text-white hover:bg-teal-700">Preview</button>
                        </div>
                        <p class="text-[11px] text-slate-400">Change: the purchase on the same day, one payment line (in a group, pick the line the change came back on). Paid back / Refund: any earlier expense.</p>
                    @endif
                </form>
            @empty
                <p class="rounded-2xl border border-dashed border-slate-300 p-4 text-slate-400">No incomes named like change, returned money, refund or given back.</p>
            @endforelse
        </section>

        <section class="space-y-3">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Voluntary expenses that may be money given back ({{ $expenses->count() }})</h2>
            @forelse($expenses as $item)
                @php $expense = $item['expense']; @endphp
                <form method="GET" action="{{ route('old-entries.preview') }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
                    <input type="hidden" name="expense_id" value="{{ $expense->id }}">
                    <input type="hidden" name="mode" value="{{ \App\Services\OldEntryFixService::MODE_GIVEN_BACK }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <a href="{{ route('expenses.show', $expense) }}" class="text-sm font-bold text-slate-900 hover:text-indigo-600 dark:text-white">#{{ $expense->id }} {{ $expense->description }}</a>
                            <div class="text-slate-500">{{ $expense->date->format('d M Y') }} · {{ $expense->payment_method ?: 'Cash' }} · {{ $expense->category?->label ?? 'Uncategorized' }}</div>
                        </div>
                        <div class="text-base font-black text-rose-600">₹{{ number_format($expense->totalAmount(), 2) }}</div>
                    </div>
                    @if($item['targets']->isEmpty())
                        <p class="text-slate-400">No income in the 60 days before it to attach it to.</p>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_2fr_auto] gap-2">
                            <span class="self-center font-semibold text-slate-600">{{ $modeLabels[\App\Services\OldEntryFixService::MODE_GIVEN_BACK] }}</span>
                            <select name="income_id" required class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                                @foreach($item['targets'] as $income)
                                    <option value="{{ $income->id }}">{{ $income->date->format('d M') }} · {{ $income->source }} · {{ $income->payment_method ?: 'Cash' }} ₹{{ number_format((float) $income->amount, 2) }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-xl bg-teal-600 px-3 py-2 font-bold text-white hover:bg-teal-700">Preview</button>
                        </div>
                    @endif
                </form>
            @empty
                <p class="rounded-2xl border border-dashed border-slate-300 p-4 text-slate-400">No voluntary expenses paid with one method.</p>
            @endforelse
        </section>

        <section class="space-y-3">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Fixes done</h2>
            @forelse($recentFixes as $log)
                @php $undone = ! empty($log->new_values['undone_at']); @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900 {{ $undone ? 'opacity-60' : '' }}">
                    <div>
                        <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $log->reason }}</div>
                        <div class="text-slate-400">{{ $log->created_at?->format('d M Y H:i') }}{{ $log->action === 'data_fix' ? ' · one-time fix from the update' : '' }}{{ $undone ? ' · undone '.$log->new_values['undone_at'] : '' }}</div>
                    </div>
                    @unless($undone)
                        <form method="POST" action="{{ route('old-entries.undo', $log) }}" onsubmit="return confirm('Undo this fix and bring the old entries back?')">
                            @csrf
                            <button class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 font-bold text-amber-800 hover:bg-amber-100">Undo</button>
                        </form>
                    @endunless
                </div>
            @empty
                <p class="text-slate-400">No fixes yet.</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
