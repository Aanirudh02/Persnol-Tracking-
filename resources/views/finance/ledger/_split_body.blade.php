@php
    $personName = $row['friend']?->name ?? 'Friend';
    $paymentTotal = $split->payments->count();
    $deleteAsk = [
        'title' => 'Delete this split?',
        'message' => 'The split is removed'.($paymentTotal > 0 ? ' together with its '.$paymentTotal.' '.Str::plural('payment', $paymentTotal) : '').'. '.$personName.'’s total changes.',
        'lines' => [['label' => $split->description, 'detail' => '₹'.number_format((float) $split->total_amount, 2)]],
        'field' => 'confirmed',
        'choices' => [['value' => '1', 'label' => 'Delete split', 'detail' => $split->date->format('d M Y'), 'tone' => 'danger']],
    ];
@endphp
<div class="space-y-3">
    <x-saved-note :text="$split->notes" />
    <p class="text-sm text-slate-600">
        Bill <b class="text-slate-900">₹{{ number_format((float) $split->total_amount, 2) }}</b>{{ $split->payment_method ? ', '.$split->payment_method : '' }}.
        My share ₹{{ number_format((float) $split->my_share, 2) }}, {{ $personName }}’s share ₹{{ number_format((float) $split->friend_share, 2) }}.
        I paid ₹{{ number_format((float) $split->paid_by_me_amount, 2) }}, {{ $personName }} paid ₹{{ number_format((float) $split->paid_by_friend_amount, 2) }}.
    </p>

    @if($row['sign'] === 0)
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">Nobody owes anything for this split.</p>
    @else
        @include('finance.ledger._boxes', ['firstLabel' => $row['sign'] > 0 ? 'Owes me' : 'I owe'])
    @endif

    <div class="flex flex-wrap gap-2">
        @if($split->expense_id)
            <a href="{{ route('expenses.edit', $split->expense_id) }}" class="ra-btn">Edit from its expense</a>
        @else
            <a href="{{ route('friend-splits.edit', $split) }}" class="ra-btn">Edit</a>
            <form action="{{ route('friend-splits.destroy', $split) }}" method="POST" data-link-choice="{{ json_encode($deleteAsk) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="ra-btn is-danger">Delete</button>
            </form>
        @endif
    </div>

    @if($split->payments->isNotEmpty())
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-sm">
            @foreach($split->payments->sortByDesc('paid_on') as $payment)
                @php
                    $amount = (float) $payment->amount;
                    $paymentAsk = [
                        'title' => 'Delete this payment?',
                        'message' => 'What is left goes back up by this amount.'.($payment->in_register ? ' Its cash register line is removed too.' : ''),
                        'lines' => [['label' => 'Payment, '.$payment->paid_on->format('d M Y'), 'detail' => '₹'.number_format(abs($amount), 2)]],
                        'field' => 'confirmed',
                        'choices' => [['value' => '1', 'label' => 'Delete payment', 'detail' => $split->description, 'tone' => 'danger']],
                    ];
                @endphp
                <li class="px-3 py-2.5" data-panels>
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-slate-900">
                                ₹{{ number_format(abs($amount), 2) }}
                                @if($amount < 0)
                                    <span class="lg-pill bg-sky-100 text-sky-800">Returned</span>
                                @endif
                            </p>
                            <p class="text-xs text-slate-500 [overflow-wrap:anywhere]">
                                {{ collect([$payment->paid_on->format('d M Y'), $payment->payment_method ?: 'No method', $payment->notes])->filter()->implode(' · ') }}
                                @if($payment->in_register)
                                    <span class="font-semibold text-indigo-700">· In cash register</span>
                                @endif
                            </p>
                        </div>
                        <x-row-actions :title="'Payment of ₹'.number_format(abs($amount), 2)">
                            <x-action-item data-panel-open="split-payment-{{ $payment->id }}">Edit</x-action-item>
                            <x-action-item :action="route('friend-splits.payments.destroy', [$split, $payment])" method="DELETE" danger :ask="$paymentAsk">Delete</x-action-item>
                        </x-row-actions>
                    </div>
                    <form id="split-payment-{{ $payment->id }}" data-panel method="POST" action="{{ route('friend-splits.payments.update', [$split, $payment]) }}" class="mt-2 hidden space-y-2">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="notes" value="{{ $payment->notes }}">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                            <input type="number" step="0.01" min="0.01" name="amount" value="{{ number_format(abs($amount), 2, '.', '') }}" required aria-label="Amount" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
                            <input type="date" name="paid_on" value="{{ $payment->paid_on->toDateString() }}" required aria-label="Date" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
                            <select name="payment_method" aria-label="Payment method" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
                                @foreach($paymentMethods as $method)
                                    <option value="{{ $method }}" @selected($payment->payment_method === $method)>{{ $method }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-xl bg-slate-900 px-4 py-2 font-bold text-white hover:bg-slate-700">Save</button>
                        </div>
                        <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600">
                            <input type="checkbox" name="in_register" value="1" @checked($payment->in_register) class="rounded border-slate-300">
                            <span>Show it in the Daily Cash Register</span>
                        </label>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    @if($row['sign'] !== 0)
        @include('finance.ledger._add_payment', [
            'paymentUrl' => route('friend-splits.payments.store', $split),
            'left' => $row['left'],
            'extra' => $row['extra'],
            'sign' => $row['sign'],
            'tickName' => 'in_register',
            'tickLabel' => 'Also add it to the Daily Cash Register, as its own line (not income, not expense)',
        ])
    @endif
</div>
