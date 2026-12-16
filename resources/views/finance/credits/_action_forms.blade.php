{{-- The forms behind Settle and File as; one is open at a time (data-panels around them). --}}
<!-- Close Debt Form (Friend Paid Back -> Adds Income) -->
@if($item->type === 'debt' && $item->remaining() > 0)
    <form id="close-debt-{{ $item->id }}" data-panel action="{{ route('credits.close', $item) }}" method="POST" class="hidden rounded-2xl border border-emerald-300 bg-emerald-50/70 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-emerald-900 flex items-center justify-between">
            <span>Close Debt & Record as Income</span>
            <span class="text-xs bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-lg font-black">Remaining: ₹{{ number_format($item->remaining(), 2) }}</span>
        </div>
        <p class="text-slate-600">Marks this debt as <strong>Fully Paid</strong> and automatically records <strong>₹{{ number_format($item->remaining(), 2) }}</strong> as an Income entry from {{ $item->friend?->name ?? 'Friend' }}.</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Date Received</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Payment Method</label>
                <select name="payment_method" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    @foreach($paymentMethods as $method)
                        <option value="{{ $method }}" @selected(($item->payment_method ?: 'Cash') === $method)>{{ $method }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-xl bg-emerald-600 hover:bg-emerald-500 py-2 font-bold text-white shadow-sm transition">
                    Confirm Close & Add Income
                </button>
            </div>
        </div>
    </form>
@endif

<!-- Close Credit Form (I Paid Back -> Adds Normal Expense) -->
@if($item->type === 'credit' && $item->remaining() > 0)
    <form id="close-credit-{{ $item->id }}" data-panel action="{{ route('credits.close', $item) }}" method="POST" class="hidden rounded-2xl border border-indigo-300 bg-indigo-50/70 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-indigo-900 flex items-center justify-between">
            <span>Close Credit & Record as Normal Expense</span>
            <span class="text-xs bg-indigo-100 text-indigo-800 px-2 py-0.5 rounded-lg font-black">Remaining: ₹{{ number_format($item->remaining(), 2) }}</span>
        </div>
        <p class="text-slate-600">Marks this credit as <strong>Fully Paid</strong> and automatically records <strong>₹{{ number_format($item->remaining(), 2) }}</strong> as a Normal Expense entry to {{ $item->friend?->name ?? 'Friend' }}.</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Date Repaid</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Payment Method</label>
                <select name="payment_method" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
                    @foreach($paymentMethods as $method)
                        <option value="{{ $method }}" @selected(($item->payment_method ?: 'Cash') === $method)>{{ $method }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-500 py-2 font-bold text-white shadow-sm transition">
                    Confirm Close & Add Expense
                </button>
            </div>
        </div>
    </form>
@endif

<!-- Record as Normal Expense Inline Form (Credit Repayment OR Debt Lent) -->
@php
    $isDebt = $item->type === 'debt';
    $defaultAmt = $isDebt ? (float) $item->amount : ((float) $item->amount_paid > 0 ? (float) $item->amount_paid : (float) $item->remaining());
    $rawDate = $item->payments->last()?->paid_on ?? $item->date ?? now();
    $suggestedDate = \Carbon\Carbon::parse($rawDate)->toDateString();
    $suggestedRepay = (float) $item->amount_paid > 0 ? (float) $item->amount_paid : (float) $item->remaining();
@endphp
<form id="record-expense-{{ $item->id }}" data-panel action="{{ route('credits.record-as-expense', $item) }}" method="POST" class="hidden rounded-2xl border border-emerald-200 bg-emerald-50/60 p-3 text-xs space-y-2">
    @csrf
    <div class="font-bold text-emerald-900">
        {{ $isDebt ? 'Record Money Lent as Normal Expense' : 'Record Credit Repayment as Normal Expense' }}
    </div>
    <p class="text-slate-600">
        {{ $isDebt ? 'Files the cash given/lent under normal expenses. Amount defaults to ₹'.number_format($defaultAmt, 2).'.' : 'Files this repayment under standard / college expenses. Pre-filled with paid amount (₹'.number_format($defaultAmt, 2).').' }}
    </p>
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
        <div>
            <label class="font-semibold text-slate-700 block mb-1">Amount (₹)</label>
            <input type="number" step="0.01" name="amount" value="{{ $defaultAmt }}" max="{{ $item->amount }}" min="0.01" required placeholder="Amount" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-emerald-800">
        </div>
        <div>
            <label class="font-semibold text-slate-700 block mb-1">Date</label>
            <input type="date" name="date" value="{{ $suggestedDate }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
        </div>
        <div>
            <label class="font-semibold text-slate-700 block mb-1">Payment Method</label>
            <select name="payment_method" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}" @selected(($item->payment_method ?: ($item->payments->last()?->payment_method ?? 'Cash')) === $method)>{{ $method }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end">
            <button class="w-full rounded-xl bg-emerald-700 px-3 py-2 font-bold text-white hover:bg-emerald-800">Submit Normal Expense</button>
        </div>
    </div>
</form>

@if($item->type === 'credit')
    <!-- Record as Personal Expense Inline Form (Credit Repayment Only) -->
    <form id="record-personal-expense-{{ $item->id }}" data-panel action="{{ route('credits.record-as-personal-expense', $item) }}" method="POST" class="hidden rounded-2xl border border-purple-200 bg-purple-50/60 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-purple-900">Record Credit Repayment as Personal Expense</div>
        <p class="text-slate-600">Files this repayment under personal & family domain. Pre-filled with paid amount (₹{{ number_format($suggestedRepay, 2) }}) and payment date ({{ \Carbon\Carbon::parse($suggestedDate)->format('d M Y') }}).</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6">
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Repay Amount (₹)</label>
                <input type="number" step="0.01" name="amount" value="{{ $suggestedRepay }}" max="{{ $item->amount }}" min="0.01" required placeholder="Repay Amount" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-purple-800">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Repayment Date</label>
                <input type="date" name="date" value="{{ $suggestedDate }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Category</label>
                <select name="category_id" data-category-picker class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                    <x-category-options :categories="$personalCategories" />
                </select>
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Classification</label>
                <select name="classification" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                    <option value="necessary">Necessary</option>
                    <option value="discretionary">Discretionary</option>
                    <option value="luxury">Luxury</option>
                </select>
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Payment Method</label>
                <select name="payment_method" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                    @foreach($paymentMethods as $method)
                        <option value="{{ $method }}" @selected(($item->payments->last()?->payment_method ?? $item->payment_method) === $method)>{{ $method }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button class="w-full rounded-xl bg-purple-700 px-3 py-2 font-bold text-white hover:bg-purple-800">Submit Personal</button>
            </div>
        </div>
    </form>
@endif

<!-- Record as Income Inline Form (Debt) -->
@if($item->type === 'debt' && $item->remaining() > 0)
    <form id="record-income-{{ $item->id }}" data-panel action="{{ route('credits.record-as-income', $item) }}" method="POST" class="hidden rounded-2xl border border-teal-200 bg-teal-50/60 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-teal-900">Record Recovered Debt as Income Entry</div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
            <input type="number" step="0.01" name="amount" value="{{ $item->remaining() }}" max="{{ $item->remaining() }}" min="0.01" required placeholder="Collected Amount" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
            <input type="date" name="date" value="{{ $suggestedDate }}" required class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            <select name="payment_method" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
            <button class="rounded-xl bg-teal-700 px-3 py-1.5 font-bold text-white hover:bg-teal-800">Submit Income</button>
        </div>
    </form>
@endif

<!-- Settle with Discount Inline Form -->
@if($item->remaining() > 0)
    <form id="settle-discount-{{ $item->id }}" data-panel action="{{ route('credits.settle-discounted', $item) }}" method="POST" class="hidden rounded-2xl border border-amber-200 bg-amber-50/60 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-amber-900">Settle with Discount (Forgive remaining portion)</div>
        <p class="text-slate-600">Remaining ₹{{ number_format($item->remaining(), 2) }}. Enter how much was actually paid/received and how much is forgiven/discounted.</p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
            <div>
                <label class="font-semibold text-slate-700 block">Paid Amount (₹)</label>
                <input type="number" step="0.01" min="0" name="settled_amount" value="0.00" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block">Forgiven / Discount (₹)</label>
                <input type="number" step="0.01" min="0.01" name="discount_amount" value="{{ number_format($item->remaining(), 2, '.', '') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-amber-700">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block">Settled On Date</label>
                <input type="date" name="paid_on" value="{{ $suggestedDate }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs">
            </div>
            <div class="flex items-end">
                <button class="w-full rounded-xl bg-amber-600 px-3 py-2 font-bold text-white hover:bg-amber-700">Mark Settled</button>
            </div>
        </div>
    </form>

    <!-- No-Pay Settle (₹0 Close / Waive Off) Inline Form -->
    <form id="settle-nopay-{{ $item->id }}" data-panel action="{{ route('credits.settle-no-pay', $item) }}" method="POST" class="hidden rounded-2xl border border-emerald-300 bg-emerald-50/70 p-3 text-xs space-y-2">
        @csrf
        <div class="font-bold text-emerald-900 flex items-center justify-between">
            <span>No-Pay Settle (₹0 Payment / Waive Off in Full)</span>
            <span class="text-xs bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-lg font-black">Waiving: ₹{{ number_format($item->remaining(), 2) }}</span>
        </div>
        <p class="text-slate-600">
            @if($item->type === 'debt')
                Forgive remaining <strong>₹{{ number_format($item->remaining(), 2) }}</strong> owed by {{ $item->friend?->name ?? 'Friend' }} without collecting money. Daily cash & GPay registers will NOT be affected.
            @else
                Waive remaining <strong>₹{{ number_format($item->remaining(), 2) }}</strong> you owe to {{ $item->friend?->name ?? 'Friend' }} with ₹0 payment. Daily cash & GPay registers will NOT be affected.
            @endif
        </p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Reason / Note</label>
                <input type="text" name="reason" value="Waived off / Settled with ₹0" placeholder="e.g. Waived off by agreement" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </div>
            <div>
                <label class="font-semibold text-slate-700 block mb-1">Date</label>
                <input type="date" name="settled_on" value="{{ $suggestedDate }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-xl bg-emerald-600 hover:bg-emerald-500 py-2 font-bold text-white shadow-sm transition">
                    Confirm No-Pay Settle (₹0)
                </button>
            </div>
        </div>
    </form>
@endif
