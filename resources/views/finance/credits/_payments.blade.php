@php
    $isCredit = $item->type === 'credit';
    $isLocked = ($item->is_settled_discounted || $item->status === 'fully_paid') && $item->payments->isNotEmpty();
    $listId = 'payments-'.$item->id;
@endphp

<div id="{{ $listId }}" class="group {{ $isLocked ? 'is-locked' : '' }} space-y-3 rounded-2xl border border-slate-100 bg-slate-50 p-3 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-bold uppercase tracking-wide text-slate-500">
            {{ $isCredit ? 'Payments' : 'Received' }}
            @if($item->payments->isNotEmpty())
                <span class="font-semibold normal-case text-slate-400">· {{ $item->payments->count() }} · ₹{{ number_format((float) $item->payments->sum('amount'), 2) }}</span>
            @endif
        </h3>
        @if($isLocked)
            <button type="button" onclick="document.getElementById('{{ $listId }}').classList.toggle('is-locked')" class="flex items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-bold text-indigo-600 hover:text-indigo-800">
                <span class="group-[.is-locked]:hidden">🔓 Editing · Lock again</span>
                <span class="hidden group-[.is-locked]:inline">🔒 Locked (Settled) · <span class="underline">Edit payments</span></span>
            </button>
        @endif
    </div>

    @if($item->payments->isNotEmpty())
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
            @foreach($item->payments as $payment)
                @php
                    $filedAs = $payment->expense ?? $payment->personalExpense ?? $payment->income;
                    $filedKind = $filedAs ? match (true) {
                        $filedAs instanceof \App\Models\Expense => 'Expense',
                        $filedAs instanceof \App\Models\PersonalExpense => 'Personal expense',
                        default => 'Income',
                    } : null;
                    $filedLabel = $filedAs ? $filedKind.' #'.$filedAs->id : null;
                    $filedAmount = $filedAs ? ($filedAs instanceof \App\Models\Expense ? $filedAs->totalAmount() : (float) $filedAs->amount) : 0;
                    $paymentDeleteChoice = [
                        'title' => 'Delete this payment?',
                        'message' => $filedAs
                            ? 'It was filed as '.$filedLabel.'. What should happen to it?'
                            : 'The '.$item->type.' balance goes back up by ₹'.number_format((float) $payment->amount, 2).'.',
                        'lines' => [['label' => 'Payment · '.$payment->paid_on->format('d M Y'), 'detail' => '₹'.number_format((float) $payment->amount, 2).' · '.($payment->payment_method ?: '—')]],
                        'field' => 'credit_link_action',
                        'choices' => $filedAs
                            ? [
                                ['value' => 'keep_record', 'label' => 'Delete payment only', 'detail' => $filedLabel.' (₹'.number_format($filedAmount, 2).') stays, no longer linked.', 'tone' => 'neutral'],
                                ['value' => 'delete_record', 'label' => 'Also delete '.$filedLabel, 'detail' => 'Removes the payment and the '.strtolower($filedKind ?? '').' it was filed as.', 'tone' => 'danger'],
                            ]
                            : [['value' => 'keep_record', 'label' => 'Delete payment', 'detail' => 'Nothing else is linked to it.', 'tone' => 'danger']],
                    ];
                @endphp
                <li class="px-3 py-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="font-bold text-slate-900">₹{{ number_format((float) $payment->amount, 2) }}</span>
                            <span class="text-slate-400">·</span>
                            <span class="text-slate-600">{{ $payment->paid_on->format('d M Y') }}</span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-600">{{ $payment->payment_method ?: 'Payment' }}</span>
                            @if($payment->notes)
                                <span class="max-w-[220px] truncate italic text-slate-400" title="{{ $payment->notes }}">{{ $payment->notes }}</span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @include('finance.credits._payment_expense_link', ['item' => $item, 'payment' => $payment])
                            <button type="button" onclick="document.getElementById('edit-payment-{{ $payment->id }}').classList.toggle('hidden')" class="rounded-lg border border-slate-200 px-2 py-0.5 font-semibold text-slate-700 hover:bg-slate-50 group-[.is-locked]:hidden">Edit</button>
                            <form method="POST" action="{{ route('credits.payments.destroy', [$item, $payment]) }}" class="group-[.is-locked]:hidden" data-link-choice="{{ json_encode($paymentDeleteChoice) }}">
                                @csrf
                                @method('DELETE')
                                <button class="rounded-lg border border-rose-200 px-2 py-0.5 font-bold text-rose-600 hover:bg-rose-50" aria-label="Delete payment" title="Delete payment">&times;</button>
                            </form>
                        </div>
                    </div>

                    <form id="edit-payment-{{ $payment->id }}" method="POST" action="{{ route('credits.payments.update', [$item, $payment]) }}" class="hidden mt-2 grid grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50/60 p-2 sm:grid-cols-[1fr_1fr_1fr_auto_auto]">
                        @csrf
                        @method('PUT')
                        <input type="number" step="0.01" min="0.01" name="amount" value="{{ $payment->amount }}" required aria-label="Amount" class="rounded-xl border border-slate-300 bg-white px-2 py-2 font-bold">
                        <input type="date" name="paid_on" value="{{ $payment->paid_on->toDateString() }}" required aria-label="Date" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                        <select name="payment_method" aria-label="Payment method" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                            @foreach($paymentMethods as $method)
                                <option value="{{ $method }}" @selected($payment->payment_method === $method)>{{ $method }}</option>
                            @endforeach
                        </select>
                        <button class="rounded-xl bg-slate-900 px-3 py-2 font-bold text-white hover:bg-slate-700">Save</button>
                        <button type="button" onclick="document.getElementById('edit-payment-{{ $payment->id }}').classList.add('hidden')" class="rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                    </form>
                    @if($filedAs)
                        <x-linked-sync-prompt
                            :form-id="'edit-payment-'.$payment->id"
                            :linked="[['label' => $filedLabel.' · ₹'.number_format($filedAmount, 2).' · '.($filedAs->payment_method ?: '—').' · '.$filedAs->date?->format('d M Y'), 'url' => $filedAs instanceof \App\Models\Income ? route('income.show', $filedAs) : ($filedAs instanceof \App\Models\Expense ? route('expenses.show', $filedAs) : route('personal-expenses.index'))]]"
                            :target-label="'the linked '.strtolower($filedKind ?? '')"
                            :fields="[
                                ['key' => 'amount', 'input' => 'amount', 'label' => 'Amount'],
                                ['key' => 'date', 'input' => 'paid_on', 'label' => 'Date'],
                                ['key' => 'payment_method', 'input' => 'payment_method', 'label' => 'Payment method'],
                            ]"
                        />
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if($item->remaining() > 0)
        <form method="POST" action="{{ route('credits.payments', $item) }}" class="space-y-2 rounded-xl border border-slate-200 bg-white p-3 group-[.is-locked]:hidden">
            @csrf
            <div class="font-semibold text-slate-700">{{ $isCredit ? 'Add payment' : 'Add money received' }}</div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                <input type="number" step="0.01" min="0.01" max="{{ $item->remaining() }}" name="amount" required aria-label="Amount" placeholder="Amount (₹{{ number_format($item->remaining(), 2) }} left)" class="rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
                <input type="date" name="paid_on" value="{{ date('Y-m-d') }}" required aria-label="Date" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
                <select name="payment_method" aria-label="Payment method" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
                    @foreach($paymentMethods as $method)
                        <option value="{{ $method }}">{{ $method }}</option>
                    @endforeach
                </select>
                <button class="rounded-xl bg-slate-900 px-4 py-2 font-bold text-white hover:bg-slate-700">Add</button>
            </div>
            @if($isCredit)
                <label class="inline-flex cursor-pointer select-none items-center gap-2 text-[11px] font-semibold text-slate-600">
                    <input type="checkbox" name="register_as_expense" value="1" class="rounded border-slate-300">
                    <span>Also register this payment as a separate expense (linked to this credit)</span>
                </label>
            @else
                <label class="inline-flex cursor-pointer select-none items-center gap-2 text-[11px] font-semibold text-slate-600">
                    <input type="checkbox" name="register_as_income" value="1" class="rounded border-slate-300">
                    <span>Also add this money received as income (linked to this debt)</span>
                </label>
            @endif
        </form>
    @endif
</div>
