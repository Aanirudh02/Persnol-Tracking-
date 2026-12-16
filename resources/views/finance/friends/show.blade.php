<x-app-layout title="{{ $friend->name }}">
    @php
        $settleOpen = request()->boolean('settle') || $errors->has('amounts');
        $iOweRows = $openRows->where('sign', -1);
        $owesMeRows = $openRows->where('sign', 1);
        $hasCreditDebt = $openRows->contains(fn ($row) => $row['kind'] !== 'split');
        $hasSplit = $openRows->contains(fn ($row) => $row['kind'] === 'split');
    @endphp
    <div class="space-y-5" data-panels>
        <div>
            <a href="{{ route('friends.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-900">&larr; Friends & Splits</a>
            <div class="mt-1 flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold text-slate-900 [overflow-wrap:anywhere]">{{ $friend->name }}@if($friend->is_one_time) <span class="lg-pill ml-1 bg-slate-100 align-middle text-slate-600">One-time</span>@endif</h1>
                    <p class="text-sm text-slate-500">
                        @if($net > 0)
                            Owes me <strong class="text-emerald-700">₹{{ number_format($net, 2) }}</strong>
                        @elseif($net < 0)
                            I owe <strong class="text-rose-700">₹{{ number_format(abs($net), 2) }}</strong>
                        @else
                            {{ $openRows->isEmpty() ? 'Settled' : 'Equal, but some entries are still open' }}
                        @endif
                        @if($friend->phone || $friend->email)
                            · {{ collect([$friend->phone, $friend->email])->filter()->implode(' · ') }}
                        @endif
                    </p>
                    <x-saved-note :text="$friend->notes" />
                </div>
                <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                    @if($openRows->isNotEmpty())
                        <button type="button" data-panel-open="settle-person" class="flex-1 rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 sm:flex-none">Settle</button>
                    @endif
                    <x-row-actions label="Add" :title="'Add for '.$friend->name" class="flex-1 sm:flex-none [&>.ra-btn]:w-full">
                        <x-action-item onclick="document.getElementById('add-split-modal').classList.remove('hidden')" note="We shared a bill">Split</x-action-item>
                        <x-action-item :href="route('credits.index', ['type' => 'credit', 'friend_id' => $friend->id, 'add' => 1])" :note="'I owe '.$friend->name">Credit</x-action-item>
                        <x-action-item :href="route('credits.index', ['type' => 'debt', 'friend_id' => $friend->id, 'add' => 1])" :note="$friend->name.' owes me'">Debt</x-action-item>
                    </x-row-actions>
                    @if($friend->is_one_time)
                        <form method="POST" action="{{ route('friends.save-as-friend', $friend) }}">
                            @csrf
                            <button class="ra-btn">Save as friend</button>
                        </form>
                    @endif
                    <a href="{{ route('friends.edit', $friend) }}" class="ra-btn">Edit</a>
                </div>
            </div>
        </div>

        @if($openRows->isNotEmpty())
            <form id="settle-person" data-panel data-settle-form method="POST" action="{{ route('friends.settle', $friend) }}" class="{{ $settleOpen ? '' : 'hidden' }} space-y-4 rounded-2xl border border-slate-300 bg-white p-4 text-sm shadow-sm sm:p-5">
                @csrf
                <div>
                    <h2 class="text-base font-bold text-slate-900">Settle with {{ $friend->name }}</h2>
                    <p class="text-slate-500">Each open entry has its own amount. Change it, or clear it to leave that entry open.</p>
                </div>
                <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200" data-fe-for="amounts" tabindex="-1">
                    @foreach($openRows as $row)
                        <li class="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-3 px-3 py-2.5">
                            <label for="settle-{{ $row['key'] }}" class="min-w-0">
                                <span class="block font-semibold text-slate-900 [overflow-wrap:anywhere]">{{ $row['description'] }}</span>
                                <span class="block text-xs text-slate-500">{{ ucfirst($row['kind']) }} · {{ $row['date']->format('d M Y') }} · <b class="{{ $row['sign'] > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $row['sign'] > 0 ? 'owes me' : 'I owe' }} ₹{{ number_format($row['left'], 2) }}</b></span>
                            </label>
                            <input id="settle-{{ $row['key'] }}" type="number" step="0.01" min="0" name="amounts[{{ $row['key'] }}]" value="{{ old('amounts.'.$row['key'], number_format($row['left'], 2, '.', '')) }}" data-settle-sign="{{ $row['sign'] }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-right font-bold">
                        </li>
                    @endforeach
                </ul>
                <p data-settle-total aria-live="polite" data-name="{{ $friend->name }}" class="rounded-xl bg-slate-100 px-3 py-2.5 font-semibold text-slate-800"></p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="settle-date" class="mb-1 block font-semibold text-slate-700">Date</label>
                        <input id="settle-date" type="date" name="paid_on" value="{{ old('paid_on', date('Y-m-d')) }}" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Payment method</label>
                        <select name="payment_method" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5">
                            @foreach($paymentMethods as $method)
                                <option value="{{ $method }}" @selected(old('payment_method') === $method)>{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label for="settle-notes" class="mb-1 block font-semibold text-slate-700">Note (optional)</label>
                        <input id="settle-notes" type="text" name="notes" value="{{ old('notes') }}" maxlength="1000" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5">
                    </div>
                </div>
                <div class="space-y-2 text-slate-700">
                    @if($hasCreditDebt)
                        <label class="flex cursor-pointer items-start gap-2"><input type="checkbox" name="file_payments" value="1" @checked(old('file_payments')) class="mt-1 rounded border-slate-300"><span>Also record credit payments as expenses and debt payments as income</span></label>
                    @endif
                    @if($hasSplit)
                        <label class="flex cursor-pointer items-start gap-2"><input type="checkbox" name="in_register" value="1" @checked(old('in_register')) class="mt-1 rounded border-slate-300"><span>Also add split payments to the Daily Cash Register</span></label>
                    @endif
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-slate-900 py-3 font-semibold text-white hover:bg-slate-700">Save payments</button>
                    <button type="button" data-panel-open="settle-person" class="rounded-xl border border-slate-300 px-5 py-3 font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                </div>
            </form>
        @endif

        @include('finance.ledger._filters', ['statuses' => \App\Services\LedgerService::STATUSES, 'placeholder' => 'Search a description'])
        @include('finance.ledger._list', ['named' => false, 'emptyText' => request()->hasAny(['q', 'status']) ? 'Nothing matches.' : 'No splits, credits or debts with '.$friend->name.' yet.'])

        @if($settlements->isNotEmpty())
            <section class="space-y-2">
                <h2 class="text-base font-bold text-slate-900">Earlier settlements</h2>
                <p class="text-sm text-slate-500">Saved for the person, not for one entry. They count in the total. You can move one to the entry it was paid for; the total stays the same.</p>
                <ul class="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white text-sm shadow-sm">
                    @foreach($settlements as $settlement)
                        @php $targets = $settlement->direction === 'friend_paid_me' ? $owesMeRows : $iOweRows; @endphp
                        <li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="font-bold text-slate-900">₹{{ number_format((float) $settlement->amount, 2) }} <span class="font-medium text-slate-600">{{ $settlement->direction === 'i_paid_friend' ? 'I paid '.$friend->name : $friend->name.' paid me' }}</span></p>
                                <p class="text-xs text-slate-500">{{ $settlement->date->format('d M Y') }} · {{ $settlement->payment_method }}</p>
                                <x-saved-note :text="$settlement->notes" />
                            </div>
                            @if($targets->isNotEmpty())
                                <form method="POST" action="{{ route('friends.settlements.assign', [$friend, $settlement]) }}" class="flex gap-2">
                                    @csrf
                                    <select name="entry" required aria-label="Entry it was paid for" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 sm:w-60">
                                        <option value="">Choose the entry</option>
                                        @foreach($targets as $row)
                                            <option value="{{ $row['key'] }}">{{ $row['description'] }}, ₹{{ number_format($row['left'], 2) }} left</option>
                                        @endforeach
                                    </select>
                                    <button class="ra-btn">Move</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @include('finance.friends._split_modal', ['selectedFriendId' => $friend->id])
</x-app-layout>
