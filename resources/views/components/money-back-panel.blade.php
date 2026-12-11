@props([
    'record',
    'type' => 'expense',
    'methods' => [],
])

@use('App\Models\MoneyBack')

@php
    $isIncome = $type === 'income';
    $storeRoute = match ($type) {
        'income' => route('money-back.income', $record),
        'personal' => route('money-back.personal', $record),
        default => route('money-back.expense', $record),
    };
    $expectRoute = match ($type) {
        'personal' => route('money-back.expect-personal', $record),
        'expense' => route('money-back.expect-expense', $record),
        default => null,
    };
    $kinds = $isIncome ? [MoneyBack::KIND_GIVEN_BACK] : [MoneyBack::KIND_PAID_BACK, MoneyBack::KIND_REFUND];
    $methodList = collect($methods ?: app(\App\Services\OptionsService::class)->names('payment_method'))->reject(fn ($method) => strtolower($method) === 'split')->values();
    $rows = $record->moneyBacks;
    $gross = $isIncome ? (float) $record->amount : $record->totalAmount();
    $net = $record->netAmount();
    $formId = 'money-back-'.$type.'-'.$record->id;
@endphp

<div {{ $attributes->merge(['class' => 'rounded-3xl border border-teal-200 bg-white p-5 shadow-sm space-y-4 text-xs']) }}>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-slate-900">↩ {{ $isIncome ? 'Given back' : 'Money back' }}</h3>
            <p class="text-slate-500">
                @if($isIncome)
                    Part of this income handed back. Not an expense: the income counts its net amount, and the cash register shows it as money out on the day.
                @else
                    Change, refunds and money paid back. Not income: the expense counts its net cost, and the cash register shows it as money in on the day.
                @endif
            </p>
        </div>
        <div class="text-right">
            <div class="text-[10px] font-bold uppercase text-slate-400">{{ $isIncome ? 'Income kept' : 'Net cost' }}</div>
            <div class="text-xl font-black text-teal-700">₹{{ number_format($net, 2) }}</div>
            @if(abs($net - $gross) >= 0.01)
                <div class="text-[10px] text-slate-400">₹{{ number_format($gross, 2) }} − ₹{{ number_format($gross - $net, 2) }} back</div>
            @endif
        </div>
    </div>

    @if(! $isIncome && $record->changeReceived() > 0)
        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            {{ $record->changeCameBackTheSameWay() ? $record->changeBackMethod() : ($record->payment_method ?: 'Cash') }}:
            gave ₹{{ number_format($record->totalAmount() + $record->changeReceived(), 2) }} · change ₹{{ number_format($record->changeReceived(), 2) }}
            @unless($record->changeCameBackTheSameWay()) back by {{ $record->changeBackMethod() }} @endunless
            → cost ₹{{ number_format($record->totalAmount(), 2) }}
        </div>
    @endif

    @if($type === 'expense' && $record->isSplit())
        <p class="rounded-xl border border-indigo-100 bg-indigo-50 px-3 py-2 text-indigo-900">This is a split expense: a friend's share is settled in Friends. Record Paid back here only for money that is not part of the split, or it counts twice.</p>
    @endif

    @if($rows->isNotEmpty())
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200">
            @foreach($rows as $row)
                <li class="flex items-center justify-between gap-3 px-3 py-2">
                    <div>
                        <span class="font-bold text-slate-800">{{ $row->kindLabel() }}</span>
                        @if($row->person)<span class="text-slate-600"> by {{ $row->person }}</span>@endif
                        <span class="text-slate-400">· {{ $row->date->format('d M Y') }}{{ $row->time ? ' '.$row->time : '' }} · {{ $row->payment_method }}</span>
                        @if($row->note)<div class="text-slate-500">{{ $row->note }}</div>@endif
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="font-bold {{ $row->isMoneyOut() ? 'text-rose-600' : 'text-emerald-600' }}">{{ $row->isMoneyOut() ? '−' : '+' }}₹{{ number_format((float) $row->amount, 2) }}</span>
                        <form method="POST" action="{{ route('money-back.destroy', $row) }}" onsubmit="return confirm('Remove this {{ strtolower($row->kindLabel()) }} of ₹{{ number_format((float) $row->amount, 2) }}?')">
                            @csrf
                            @method('DELETE')
                            <button class="rounded-lg border border-rose-200 px-2 py-0.5 font-bold text-rose-600 hover:bg-rose-50" aria-label="Remove">&times;</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if($expectRoute)
        <form method="POST" action="{{ $expectRoute }}" class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 space-y-2">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-semibold text-amber-900">⏳ To be paid back by</span>
                @if($record->isExpectingPayBack())
                    <span class="font-bold {{ $record->payBackStillDue() > 0 ? 'text-amber-800' : 'text-emerald-700' }}">
                        {{ $record->payBackStillDue() > 0 ? 'Still due ₹'.number_format($record->payBackStillDue(), 2) : '✓ Paid back' }}
                    </span>
                @endif
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-[2fr_1fr_auto] gap-2">
                <input type="text" name="pay_back_expected_from" value="{{ $record->pay_back_expected_from }}" maxlength="150" placeholder="Who will pay you back (e.g. Sanjeev bro)" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
                <input type="number" step="0.01" min="0.01" name="pay_back_expected_amount" value="{{ $record->pay_back_expected_amount }}" placeholder="₹ {{ number_format($record->totalAmount(), 2) }} (all)" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
                <button class="rounded-xl bg-amber-600 px-3 py-2 font-bold text-white hover:bg-amber-700">Save</button>
            </div>
            <p class="text-[11px] text-amber-800">Leave the name empty and save to take it off the <a href="{{ route('money-back.waiting') }}" class="font-semibold underline">Waiting to be paid back</a> list.</p>
        </form>
    @endif

    <form method="POST" action="{{ $storeRoute }}" id="{{ $formId }}" class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 space-y-2">
        @csrf
        <div class="font-semibold text-slate-700">Add {{ $isIncome ? 'given back' : 'money back' }}</div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @if(count($kinds) > 1)
                <select name="kind" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                    @foreach($kinds as $kind)
                        <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ MoneyBack::KIND_LABELS[$kind] }}</option>
                    @endforeach
                </select>
            @else
                <input type="hidden" name="kind" value="{{ $kinds[0] }}">
            @endif
            <input type="number" step="0.01" min="0.01" max="{{ $net }}" name="amount" required placeholder="Amount" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
            <select name="payment_method" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
                @foreach($methodList as $method)
                    <option value="{{ $method }}" @selected(($record->payment_method ?: 'Cash') === $method)>{{ $method }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ now()->toDateString() }}" required class="rounded-xl border border-slate-300 bg-white px-2 py-2">
            <input type="time" name="time" value="{{ now()->format('H:i') }}" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
            @unless($isIncome)
                <input type="text" name="person" maxlength="150" value="{{ $record->pay_back_expected_from }}" placeholder="Paid back by (optional)" class="rounded-xl border border-slate-300 bg-white px-2 py-2">
            @endunless
            <input type="text" name="note" maxlength="1000" placeholder="Note (optional)" class="col-span-2 rounded-xl border border-slate-300 bg-white px-2 py-2">
        </div>
        @error('amount')<p class="text-rose-600 font-semibold">{{ $message }}</p>@enderror
        @error('kind')<p class="text-rose-600 font-semibold">{{ $message }}</p>@enderror
        <button class="rounded-xl bg-teal-600 px-3 py-2 font-bold text-white hover:bg-teal-700">Save {{ $isIncome ? 'given back' : 'money back' }}</button>
    </form>
</div>
