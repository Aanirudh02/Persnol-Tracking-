<x-app-layout title="Splits">
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Splits</h1>
                <p class="text-sm text-slate-500">
                    Still open: owed to me <strong class="text-emerald-700">₹{{ number_format($openTotals['owed_to_me'], 2) }}</strong>, I owe <strong class="text-rose-700">₹{{ number_format($openTotals['i_owe'], 2) }}</strong>
                </p>
            </div>
            @if($friends->isNotEmpty())
                <button type="button" onclick="document.getElementById('add-split-modal').classList.remove('hidden')" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">+ Add split</button>
            @endif
        </div>

        @include('finance.ledger._tabs', ['active' => 'split'])
        @include('finance.ledger._filters', ['statuses' => \App\Services\LedgerService::STATUSES, 'placeholder' => 'Name or description'])
        @include('finance.ledger._list', ['named' => true, 'emptyText' => request()->hasAny(['q', 'status']) ? 'No split matches.' : 'No splits yet.'])
    </div>

    @include('finance.friends._split_modal')
</x-app-layout>
