{{-- Add payment (while something is left) or return what was paid extra. $sign: 1 the friend owes me, -1 I owe. --}}
@php $personName = $personName ?: 'Friend'; @endphp
@if($left > 0)
    <form method="POST" action="{{ $paymentUrl }}" class="space-y-2 rounded-xl border border-slate-200 bg-white p-3 group-[.is-locked]:hidden">
        @csrf
        <div class="text-sm font-semibold text-slate-700">{{ $sign > 0 ? 'Add money received' : 'Add payment' }}</div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
            <input type="number" step="0.01" min="0.01" name="amount" required aria-label="Amount" data-owed-left="{{ $left }}" placeholder="₹{{ number_format($left, 2) }} left" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
            <input type="date" name="paid_on" value="{{ date('Y-m-d') }}" required aria-label="Date" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
            <select name="payment_method" aria-label="Payment method" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
            <button class="rounded-xl bg-slate-900 px-4 py-2 font-bold text-white hover:bg-slate-700">Add</button>
        </div>
        <p data-extra-note class="hidden rounded-lg bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800" data-extra-text="{{ $sign > 0 ? $personName.' pays :extra extra, so I will owe it back.' : 'I pay :extra extra, so '.$personName.' will owe it back.' }}"></p>
        <label class="flex cursor-pointer items-start gap-2 text-xs font-semibold text-slate-600">
            <input type="checkbox" name="{{ $tickName }}" value="1" class="mt-0.5 rounded border-slate-300">
            <span>{{ $tickLabel }}</span>
        </label>
    </form>
@elseif($extra > 0)
    <form method="POST" action="{{ $paymentUrl }}" class="space-y-2 rounded-xl border border-sky-200 bg-sky-50 p-3">
        @csrf
        <input type="hidden" name="is_return" value="1">
        <div class="text-sm font-semibold text-sky-900">{{ $sign > 0 ? 'Give the extra money back to '.$personName : 'Get the extra money back from '.$personName }}</div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
            <input type="number" step="0.01" min="0.01" max="{{ $extra }}" name="amount" value="{{ $extra }}" required aria-label="Amount" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold">
            <input type="date" name="paid_on" value="{{ date('Y-m-d') }}" required aria-label="Date" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
            <select name="payment_method" aria-label="Payment method" class="min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
            <button class="rounded-xl bg-sky-700 px-4 py-2 font-bold text-white hover:bg-sky-800">{{ $sign > 0 ? 'Gave it back' : 'Got it back' }}</button>
        </div>
        @if($tickName === 'in_register')
            <label class="flex cursor-pointer items-start gap-2 text-xs font-semibold text-slate-600">
                <input type="checkbox" name="in_register" value="1" class="mt-0.5 rounded border-slate-300">
                <span>{{ $tickLabel }}</span>
            </label>
        @endif
    </form>
@endif
