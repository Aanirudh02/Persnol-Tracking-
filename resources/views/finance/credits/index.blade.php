<x-app-layout title="{{ $type === 'debt' ? 'Debts' : 'Credits' }}">
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ $type === 'debt' ? 'Debts' : 'Credits' }}</h1>
                <p class="text-sm text-slate-500">
                    {{ $type === 'debt' ? 'Money others owe me.' : 'Money I owe others.' }}
                    Still open: <strong class="{{ $type === 'debt' ? 'text-emerald-700' : 'text-rose-700' }}">₹{{ number_format($openTotal, 2) }}</strong>
                </p>
            </div>
            <button type="button" data-panel-open="add-entry" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">+ Add {{ $type }}</button>
        </div>

        @include('finance.ledger._tabs', ['active' => $type])

        @php $waitingPayBackCount = \App\Services\MoneyBackService::waitingCountFor(auth()->id()); @endphp
        @if($waitingPayBackCount > 0)
            <a href="{{ route('money-back.waiting') }}" class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:bg-amber-100">
                <span><strong>{{ $waitingPayBackCount }}</strong> {{ Str::plural('expense', $waitingPayBackCount) }} waiting to be paid back. Recorded as Paid back on the expense, not as income.</span>
                <span class="font-semibold">Open →</span>
            </a>
        @endif

        <form action="{{ route('credits.store') }}" method="POST" id="add-entry" class="{{ ($errors->any() && old('type')) || request()->boolean('add') ? '' : 'hidden' }} grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-sm shadow-sm sm:grid-cols-2 sm:p-5">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">

            <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                @if($type === 'credit')
                    Credit means <strong>you owe the friend</strong>.
                @else
                    Debt means <strong>the friend owes you</strong>.
                @endif
            </div>
            <div class="sm:col-span-2">
                <label class="font-semibold text-slate-700">Friend</label>
                <select name="friend_id" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                    @foreach($friends as $friend)
                        <option value="{{ $friend->id }}" @selected((int) old('friend_id', request('friend_id')) === $friend->id)>{{ $friend->listName() }}{{ $friend->isFriend() ? '' : ' (Not a Friend)' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-semibold text-slate-700">Amount</label>
                <input type="number" step="0.01" name="amount" required class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
            </div>
            <div>
                <label class="font-semibold text-slate-700">Initial paid</label>
                <input type="number" step="0.01" name="amount_paid" value="0" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
            </div>
            <div>
                <label class="font-semibold text-slate-700">Date</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
            </div>
            <div>
                <label class="font-semibold text-slate-700">Payment method</label>
                <select name="payment_method" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                    @foreach($paymentMethods as $method)
                        <option value="{{ $method }}">{{ $method }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-semibold text-slate-700">Due date</label>
                <input type="date" name="due_date" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
            </div>
            @include('finance.credits._monthly_fields', ['item' => null])
            <div>
                <label class="font-semibold text-slate-700">Status</label>
                <select name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                    @foreach($statuses as $status)
                        <option value="{{ $status['name'] }}">{{ $status['icon'] ?: ucfirst(str_replace('_', ' ', $status['name'])) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="font-semibold text-slate-700">Description</label>
                <input type="text" name="description" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5" placeholder="Lunch, advance, ticket share...">
            </div>
            <div class="sm:col-span-2">
                <label class="font-semibold text-slate-700">Notes</label>
                <textarea name="notes" rows="2" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5"></textarea>
            </div>
            <div class="sm:col-span-2 space-y-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs">
                <label class="flex cursor-pointer items-center gap-2 font-semibold text-slate-700">
                    <input type="checkbox" name="file_initial" value="1" @checked(old('file_initial', '1') === '1') class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>{{ $type === 'debt' ? 'Also file as expense (money I gave the friend)' : 'Also file this credit' }}</span>
                </label>
                @if($type === 'credit')
                    <div class="flex flex-wrap gap-2 pl-6">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 font-semibold text-slate-700 has-[:checked]:border-teal-400 has-[:checked]:bg-teal-50 has-[:checked]:text-teal-800">
                            <input type="radio" name="credit_filed_as" value="income" @checked(old('credit_filed_as', 'income') === 'income') class="border-slate-300 text-teal-600">
                            <span>Got the money → Income</span>
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 font-semibold text-slate-700 has-[:checked]:border-emerald-400 has-[:checked]:bg-emerald-50 has-[:checked]:text-emerald-800">
                            <input type="radio" name="credit_filed_as" value="expense" @checked(old('credit_filed_as') === 'expense') class="border-slate-300 text-emerald-600">
                            <span>Friend paid for something → Expense</span>
                        </label>
                    </div>
                @endif
                <p class="text-[11px] text-slate-500">
                    {{ $type === 'debt' ? 'Money they give back can be added as income from each payment.' : 'Each repayment can be registered as an expense from its payment row.' }}
                </p>
            </div>
            <div class="flex gap-2 sm:col-span-2">
                <button class="flex-1 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">Save {{ $type }}</button>
                <button type="button" data-panel-open="add-entry" class="rounded-xl border border-slate-300 px-4 py-2.5 font-semibold text-slate-700">Cancel</button>
            </div>
        </form>

        @include('finance.ledger._filters', ['statuses' => \App\Services\LedgerService::STATUSES, 'keep' => ['type' => $type], 'placeholder' => 'Name or description'])

        @include('finance.ledger._list', ['named' => true, 'emptyText' => request()->hasAny(['q', 'status']) ? 'No '.$type.' matches.' : 'No '.$type.' records yet.'])
    </div>
</x-app-layout>
