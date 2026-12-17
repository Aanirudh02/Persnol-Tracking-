<x-app-layout title="Personal Expense">
    <div class="max-w-2xl mx-auto space-y-6">
        <div>
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('personal-expenses.index') }}" class="text-sm font-semibold text-slate-600 hover:underline">&larr; Personal Expenses</a>
                <a href="{{ route('personal-expenses.edit', $expense) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</a>
            </div>
            <h1 class="text-2xl font-bold text-slate-900 mt-2">{{ $expense->description ?: ($expense->category?->label ?? 'Personal expense') }}</h1>
            <p class="text-sm text-slate-500">
                ₹{{ number_format($expense->totalAmount(), 2) }} · {{ $expense->category?->label ?? 'No category' }} · {{ $expense->date->format('d M Y') }}{{ $expense->time ? ' · '.substr($expense->time, 0, 5) : '' }}
                · {{ $expense->payment_method ?: 'Cash' }}
            </p>
            <p class="text-xs text-slate-500 mt-1">
                {{ $expense->payers->isEmpty() ? 'Done by' : 'Paid by' }} <strong>{{ $expense->paidByLabel() }}</strong>@if($expense->done_to) · done to <strong>{{ $expense->done_to }}</strong>@endif
                @if($expense->linkedExpense)
                    · <a href="{{ route('expenses.show', $expense->linkedExpense) }}" class="font-semibold text-indigo-600 hover:underline">also in Main expenses</a>
                @endif
            </p>
            <x-saved-note :text="$expense->notes" />
        </div>

        @if($expense->linkedExpense)
            <p class="rounded-2xl border border-indigo-100 bg-indigo-50 px-4 py-3 text-xs text-indigo-900">
                This expense is also in Main expenses, so money back recorded here also lowers that expense and shows in the Daily Cash Register.
            </p>
        @endif

        @if($expense->payers->isNotEmpty())
            <section class="rc-card" aria-label="Who paid">
                <div class="rc-card-head"><h2>Who paid</h2></div>
                <ul class="divide-y divide-slate-100">
                    @foreach($expense->payers as $payer)
                        <li class="hub-line">
                            <span><b>{{ $payer->name }}</b><small>Gave ₹{{ number_format($payer->amount_given, 2) }} by {{ $payer->payment_method }}@if((float) $payer->change_back > 0), got ₹{{ number_format($payer->change_back, 2) }} back @endif</small></span>
                            <em>₹{{ number_format($payer->paid(), 2) }}</em>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if($expense->adjusts_register && $expense->myPart() > 0)
            <p class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-700">
                Your part, ₹{{ number_format($expense->myPart(), 2) }}, is an adjustment: it left your balance and shows in the Daily Cash Register, but it is not a normal expense.
            </p>
        @endif

        <x-money-back-panel :record="$expense" type="personal" />
    </div>
</x-app-layout>
