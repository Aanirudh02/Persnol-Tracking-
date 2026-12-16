{{-- People, Splits, Credits and Debts: one line that scrolls sideways on a phone --}}
@php
    $ledgerTabs = [
        ['people', 'People', route('friends.index')],
        ['split', 'Splits', route('friend-splits.index')],
        ['credit', 'Credits (I owe)', route('credits.index', ['type' => 'credit'])],
        ['debt', 'Debts (owed to me)', route('credits.index', ['type' => 'debt'])],
    ];
@endphp
<nav aria-label="Friends and money owed" class="scroll-tabs">
    @foreach($ledgerTabs as [$tabKey, $tabLabel, $tabUrl])
        <a href="{{ $tabUrl }}" @if($tabKey === $active) aria-current="page" @endif class="shrink-0 whitespace-nowrap rounded-xl px-3.5 py-2 text-sm font-semibold transition {{ $tabKey === $active ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">{{ $tabLabel }}</a>
    @endforeach
</nav>
