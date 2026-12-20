<x-app-layout :title="$member->name.', family money'">
    @php
        $money = fn (float $amount): string => ($amount < 0 ? '−' : '').'₹'.number_format(abs($amount), fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $values = json_encode([
            'opening_balance' => $member->opening_balance === null ? '' : (float) $member->opening_balance, 'opening_as_of' => ($member->opening_as_of ?? today())->toDateString(),
            'add_to_income' => $member->add_to_income, 'add_to_expense' => $member->add_to_expense,
        ]);
        $handValues = json_encode(['in_hand' => $balance['isSet'] ? $balance['inHand'] : '', 'counted_on' => today()->toDateString(), 'notes' => '']);
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('family-money.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-900">&larr; Back to Family money</a>
                <h1 class="mt-1 text-2xl font-bold text-slate-900 [overflow-wrap:anywhere]">{{ $member->name }}</h1>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="bulk-btn" data-rec-open="hand" data-action="{{ route('family-money.in-hand', $member) }}" data-name="{{ $member->name }}" data-values="{{ $handValues }}">{{ $balance['isSet'] ? 'Correct money in hand' : 'Set money in hand' }}</button>
                <button type="button" class="bulk-btn" data-rec-open="member" data-action="{{ route('family-money.settings', $member) }}" data-name="{{ $member->name }}" data-values="{{ $values }}">{{ $balance['isSet'] ? 'Settings' : 'Set starting amount' }}</button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div class="rc-stat"><p>In hand</p><b class="{{ $balance['isSet'] && $balance['inHand'] < 0 ? 'text-rose-700' : '' }}">{{ $balance['isSet'] ? $money($balance['inHand']) : 'Not known yet' }}</b>@if($balance['corrected'] !== 0.0)<small>Corrected {{ $balance['corrected'] > 0 ? '+' : '' }}{{ $money($balance['corrected']) }}</small>@endif</div>
            <div class="rc-stat"><p>Started with</p><b>{{ $balance['isSet'] ? $money((float) $member->opening_balance) : 'Not set' }}</b>@if($member->opening_as_of)<small>{{ $member->opening_as_of->format('d M Y') }}</small>@endif</div>
            <div class="rc-stat"><p>Taken</p><b>{{ $money($balance['taken']) }}</b></div>
            <div class="rc-stat"><p>Given</p><b>{{ $money($balance['given']) }}</b></div>
            <div class="rc-stat"><p>Spent</p><b>{{ $money($balance['spent']) }}</b></div>
        </div>

        <section class="rc-card" aria-label="Every line">
            @if($history->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing yet{{ $member->opening_as_of ? ' since '.$member->opening_as_of->format('d M Y') : '' }}.</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th class="rc-w-date">Date</th><th>What</th><th class="rc-num rc-w-l">Amount</th>@if($balance['isSet'])<th class="rc-num rc-w-l">In hand after</th>@endif</tr></thead>
                        <tbody>
                            @foreach($history as $line)
                                @php $text = match ($line['kind']) { 'taken' => 'Taken from '.$line['text'], 'given' => 'Given to '.$line['text'], 'corrected' => 'Corrected to '.$money((float) $line['correction']->amount), default => $line['text'] }; @endphp
                                <tr>
                                    <td data-l="Date"><span>{{ $line['date']->format('d M Y') }}</span></td>
                                    <td class="rc-name">@if($line['url'])<a href="{{ $line['url'] }}">{{ $text }}</a>@else<span>{{ $text }}</span>@endif<small>{{ collect([$line['kind'] === 'spent' ? 'Spent' : null, $line['detail']])->filter()->implode(' · ') }}</small>@if($line['correction'])<form method="POST" action="{{ route('family-money.correction.destroy', $line['correction']) }}">@csrf @method('DELETE')<button type="submit" class="tap cursor-pointer text-xs font-semibold text-rose-700 underline">Remove</button></form>@endif</td>
                                    <td class="rc-num" data-l="Amount"><b class="{{ $line['amount'] > 0 ? 'text-emerald-700' : '' }}">{{ $line['amount'] > 0 ? '+' : '' }}{{ $money($line['amount']) }}</b></td>
                                    @if($balance['isSet'])<td class="rc-num" data-l="In hand after"><span>{{ $money($line['after']) }}</span></td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @include('finance.family._dialogs')
    </div>
</x-app-layout>
