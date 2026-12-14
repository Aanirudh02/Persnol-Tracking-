@php
    $isCredit = $item->type === 'credit';
    $fileLabel = $isCredit ? '📗 Register as expense' : '💰 Add as income';
    $chip = 'rounded-lg border px-2 py-0.5 text-[11px] font-semibold';
    $inTrash = ! $payment->expense && ! $payment->personalExpense && ! $payment->income
        && ($payment->expense_id || $payment->personal_expense_id || $payment->income_id);
@endphp

@if($payment->expense || $payment->personalExpense || $payment->income)
    <span class="inline-flex items-center gap-1.5">
        <button type="button" disabled class="{{ $chip }} cursor-not-allowed border-slate-200 bg-slate-50 text-slate-400" title="Already filed">{{ $fileLabel }}</button>
        @if($payment->expense)
            <a href="{{ route('expenses.show', $payment->expense_id) }}" class="text-[11px] font-semibold text-emerald-700 hover:underline">✅ Expense #{{ $payment->expense_id }}</a>
        @elseif($payment->personalExpense)
            <span class="text-[11px] font-semibold text-purple-700">💜 Personal expense #{{ $payment->personal_expense_id }}</span>
        @else
            <a href="{{ route('income.show', $payment->income_id) }}" class="text-[11px] font-semibold text-teal-700 hover:underline">✅ Income #{{ $payment->income_id }}</a>
        @endif
    </span>
@else
    <span class="inline-flex items-center gap-1.5">
        @if($inTrash)
            <span class="text-[11px] font-semibold text-amber-700" title="Restore it from trash to link it again, or file this payment again">🗑️ {{ $payment->income_id ? 'Income #'.$payment->income_id : 'Expense #'.($payment->expense_id ?? $payment->personal_expense_id) }} in trash</span>
        @endif
        <form action="{{ $isCredit ? route('credits.payments.register-expense', [$item, $payment]) : route('credits.payments.register-income', [$item, $payment]) }}" method="POST" class="inline">
            @csrf
            <button type="submit" class="{{ $chip }} {{ $isCredit ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' : 'border-teal-200 text-teal-700 hover:bg-teal-50' }}" title="{{ $isCredit ? 'Register this payment as its own expense, linked to this credit' : 'Add this money received as its own income, linked to this debt' }}">{{ $fileLabel }}</button>
        </form>
    </span>
@endif
