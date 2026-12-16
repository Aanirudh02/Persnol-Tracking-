{{-- The one list of splits, credits and debts. $named: show the person (lists of many people). --}}
@php
    $named = $named ?? false;
    $statusLabels = \App\Services\LedgerService::STATUSES;
    $statusPill = ['open' => 'bg-rose-100 text-rose-800', 'part' => 'bg-amber-100 text-amber-800', 'settled' => 'bg-emerald-100 text-emerald-800', 'extra' => 'bg-sky-100 text-sky-800'];
    $kindPill = ['split' => 'bg-slate-100 text-slate-700', 'credit' => 'bg-orange-100 text-orange-800', 'debt' => 'bg-lime-100 text-lime-800'];
    $money = fn (float $value): string => '₹'.number_format($value, 2);
@endphp
<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm {{ $named ? 'lg-named' : 'lg-person' }}">
    @if(count($rows) > 0)
        <div class="lg-head" aria-hidden="true">
            <span>Date</span>
            @if($named)
                <span>Name</span>
            @endif
            <span>Type</span><span>Description</span><span class="lg-num">Amount</span><span class="lg-num">Paid</span><span class="lg-num">Left</span><span>Status</span><span></span>
        </div>
    @endif
    @forelse($rows as $row)
        @php
            $entry = $row['model'];
            $pill = '<span class="lg-pill '.$statusPill[$row['status']].'">'.$statusLabels[$row['status']].'</span>';
            $kind = '<span class="lg-pill '.$kindPill[$row['kind']].'">'.ucfirst($row['kind']).'</span>';
            $name = $row['friend']?->name ?? 'Friend';
        @endphp
        <article id="entry-{{ $row['key'] }}" class="lg-row" data-ledger-row>
            <button type="button" class="lg-sum" data-ledger-toggle aria-expanded="false" aria-controls="entry-{{ $row['key'] }}-body">
                {{-- Phone: two or three short lines --}}
                <span class="lg-main lg-narrow">{{ $named ? $name : $row['description'] }}</span>
                <span class="lg-meta lg-narrow">{!! $kind !!} {!! $pill !!} <span>{{ $row['date']->format('d M Y') }}</span></span>
                @if($named)
                    <span class="lg-desc lg-narrow">{{ $row['description'] }}</span>
                @endif
                {{-- Computer: one line of columns --}}
                <span class="lg-wide">{{ $row['date']->format('d M Y') }}</span>
                @if($named)
                    <span class="lg-wide lg-cut !font-bold !text-slate-900">{{ $name }}</span>
                @endif
                <span class="lg-wide">{!! $kind !!}</span>
                <span class="lg-wide lg-cut" title="{{ $row['description'] }}">{{ $row['description'] }}</span>
                <span class="lg-amount lg-num">{{ $money($row['amount']) }}</span>
                <span class="lg-wide lg-num">{{ $money($row['paid']) }}</span>
                <span class="lg-left lg-num">
                    @if($row['extra'] > 0)
                        <b class="text-sky-700">{{ $money($row['extra']) }} extra</b>
                    @elseif($row['left'] > 0)
                        <span class="lg-narrow">Left </span><b class="{{ $row['sign'] > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $money($row['left']) }}</b>
                    @else
                        <span class="lg-wide">₹0.00</span>
                    @endif
                </span>
                <span class="lg-wide">{!! $pill !!}</span>
                <svg class="lg-chev h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div id="entry-{{ $row['key'] }}-body" class="lg-body" data-ledger-body hidden>
                @if($row['kind'] === 'split')
                    @include('finance.ledger._split_body', ['split' => $entry])
                @else
                    @include('finance.ledger._credit_body', ['item' => $entry])
                @endif
            </div>
        </article>
    @empty
        <p class="p-6 text-center text-sm text-slate-500">{{ $emptyText ?? 'Nothing here yet.' }}</p>
    @endforelse
    @if($rows instanceof \Illuminate\Contracts\Pagination\Paginator && $rows->hasPages())
        <div class="border-t border-slate-100 p-4">{{ $rows->links() }}</div>
    @endif
</div>
