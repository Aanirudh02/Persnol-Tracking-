<x-app-layout title="Waiting to be paid back">
    <div class="space-y-6">
        <x-money-tabs active="waiting" />

        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Waiting to be paid back</h1>
                <p class="text-xs text-slate-500">Normal and personal expenses someone will pay you back for. When it comes, record it as <strong>Paid back</strong>: it lowers the expense's net cost and shows as money in on the cash register that day. It is not income.</p>
            </div>
            <div class="text-right">
                <div class="text-[10px] font-bold uppercase text-slate-400">Still due ({{ $waiting->count() }})</div>
                <div class="text-2xl font-black text-amber-600">₹{{ number_format($waitingTotal, 2) }}</div>
                <a href="{{ route('credits.index') }}" class="text-[11px] font-semibold text-indigo-600 hover:underline">Credits &amp; Debts →</a>
            </div>
        </div>

        @if($byPerson->count() > 1)
            <div class="flex flex-wrap gap-2 text-xs">
                @foreach($byPerson as $person => $due)
                    <span class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 font-semibold text-amber-900">{{ $person }} · ₹{{ number_format($due, 2) }}</span>
                @endforeach
            </div>
        @endif

        <div class="rounded-3xl border border-slate-200/80 bg-white shadow-sm overflow-hidden dark:border-slate-800 dark:bg-slate-900">
            @forelse($waiting as $row)
                @php
                    $record = $row['record'];
                    $isPersonal = $row['side'] === 'personal';
                    $detailsUrl = $isPersonal ? route('personal-expenses.show', $record) : route('expenses.show', $record);
                    $storeUrl = $isPersonal ? route('money-back.personal', $record) : route('money-back.expense', $record);
                @endphp
                <div class="flex flex-col gap-3 border-b border-slate-100 p-4 text-xs last:border-b-0 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800">
                    <div class="min-w-0">
                        <a href="{{ $detailsUrl }}" class="text-sm font-bold text-slate-900 hover:text-indigo-600 dark:text-white">{{ $record->description ?: ($record->category?->label ?? 'Expense') }}</a>
                        @if($isPersonal)<span class="ml-1 rounded-full bg-pink-100 px-2 py-0.5 text-[10px] font-bold text-pink-700">Personal</span>@endif
                        <div class="text-slate-500">
                            {{ $record->date->format('d M Y') }} · {{ $record->category?->label ?? 'Uncategorized' }} · ₹{{ number_format($record->totalAmount(), 2) }}
                            · from <strong class="text-slate-700 dark:text-slate-300">{{ $record->pay_back_expected_from }}</strong>
                        </div>
                        <div class="text-slate-500">
                            Expected ₹{{ number_format($row['expected'], 2) }}
                            @if($row['paid_back'] > 0) · paid back ₹{{ number_format($row['paid_back'], 2) }} @endif
                            · <strong class="text-amber-700">still due ₹{{ number_format($row['still_due'], 2) }}</strong>
                        </div>
                    </div>
                    <form method="POST" action="{{ $storeUrl }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="hidden" name="kind" value="paid_back">
                        <input type="hidden" name="person" value="{{ $record->pay_back_expected_from }}">
                        <input type="number" step="0.01" min="0.01" max="{{ $row['still_due'] }}" name="amount" value="{{ number_format($row['still_due'], 2, '.', '') }}" required class="w-24 rounded-xl border border-slate-300 bg-white px-2 py-1.5" aria-label="Amount paid back">
                        <select name="payment_method" class="rounded-xl border border-slate-300 bg-white px-2 py-1.5" aria-label="Paid back by method">
                            @foreach($paymentMethods as $method)
                                <option value="{{ $method }}">{{ $method }}</option>
                            @endforeach
                        </select>
                        <input type="date" name="date" value="{{ now()->toDateString() }}" required class="rounded-xl border border-slate-300 bg-white px-2 py-1.5" aria-label="Date paid back">
                        <button class="rounded-xl bg-emerald-600 px-3 py-1.5 font-bold text-white hover:bg-emerald-700">Paid back</button>
                    </form>
                </div>
            @empty
                <div class="py-14 text-center text-xs text-slate-400">
                    <span class="mb-2 block text-3xl">⏳</span>
                    Nothing is waiting to be paid back. Open an expense and use <strong>To be paid back by</strong> to add one.
                </div>
            @endforelse
        </div>

        @if($settled->isNotEmpty())
            <div class="rounded-3xl border border-slate-200/80 bg-white p-4 text-xs shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 text-sm font-bold text-slate-900 dark:text-white">✓ Paid back</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($settled as $row)
                        @php $record = $row['record']; @endphp
                        <li class="flex justify-between gap-3 py-2">
                            <a href="{{ $row['side'] === 'personal' ? route('personal-expenses.show', $record) : route('expenses.show', $record) }}" class="font-semibold text-slate-700 hover:text-indigo-600 dark:text-slate-300">{{ $record->description ?: 'Expense' }} · {{ $record->pay_back_expected_from }}</a>
                            <span class="text-emerald-700">₹{{ number_format($row['paid_back'], 2) }} paid back</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>
