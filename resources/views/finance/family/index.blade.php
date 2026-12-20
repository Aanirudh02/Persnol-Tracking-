<x-app-layout title="Family money">
    @php
        $money = fn (float $amount): string => ($amount < 0 ? '−' : '').'₹'.number_format(abs($amount), fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $moveValues = fn (array $changes = []): string => json_encode([
            'returns_move_id' => '', 'from' => '', 'to' => '', 'amount' => '', 'date' => today()->toDateString(), 'payment_method' => $paymentMethods->first() ?? 'Cash',
            'is_linked' => false, 'category_id' => '', 'notes' => '', ...$changes,
        ]);
        $memberValues = fn (App\Models\FamilyMember $member): string => json_encode([
            'opening_balance' => $member->opening_balance === null ? '' : (float) $member->opening_balance,
            'opening_as_of' => ($member->opening_as_of ?? today())->toDateString(),
            'add_to_income' => $member->add_to_income,
            'add_to_expense' => $member->add_to_expense,
        ]);
        $handValues = fn (?float $inHand): string => json_encode(['in_hand' => $inHand ?? '', 'counted_on' => today()->toDateString(), 'notes' => '']);
        $idOf = fn (App\Models\FamilyMove $move, string $side): string => $side === 'from' && $move->is_from_outside ? 'outside' : (string) ($move->{$side.'_member_id'} ?? 'me');
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Family money</h1>
                <p class="text-sm text-slate-500">The money each person has in hand, and the cash that goes between you. Your own money is in the Daily Cash Register.</p>
            </div>
            @if($members->isNotEmpty())
                <button type="button" class="w-full cursor-pointer rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto" data-rec-open="move" data-action="{{ route('family-moves.store') }}" data-name="Add money move" data-values="{{ $moveValues() }}">+ Add money move</button>
            @endif
        </div>

        <nav class="scroll-tabs" aria-label="Family money">
            @foreach(App\Http\Controllers\FamilyMoneyController::TABS as $key => $label)
                <a href="{{ route('family-money.index', $key === 'balance' ? [] : ['tab' => $key]) }}" @class(['ct-tab', 'is-on' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if($members->isEmpty())
            <section class="rc-card p-8 text-center text-sm text-slate-600">
                <p>Add your family members first.</p>
                <a href="{{ route('family-members.index') }}" class="mt-3 inline-block font-semibold text-slate-900 underline">Open Family Members</a>
            </section>
        @endif

        @if($tab === 'balance' && $members->isNotEmpty())
            <section class="rc-card" aria-label="Balance">
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>Name</th><th class="rc-num rc-w-m">Started with</th><th class="rc-num rc-w-l">Taken</th><th class="rc-num rc-w-l">Given</th><th class="rc-num rc-w-m">Spent</th><th class="rc-num rc-w-m">In hand</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($balances as $row)
                                @php $member = $row['member']; @endphp
                                <tr>
                                    <td class="rc-name" data-under="{{ $row['isSet'] ? $money($row['inHand']).' in hand' : '' }}"><a href="{{ route('family-money.show', $member) }}">{{ $member->name }}</a>@if($member->relationship && strcasecmp($member->relationship, $member->name) !== 0)<small>{{ $member->relationship }}</small>@endif</td>
                                    <td class="rc-num" data-l="Started with">
                                        @if($row['isSet'])
                                            <span>{{ $money((float) $member->opening_balance) }}</span><small>{{ $member->opening_as_of?->format('d M Y') }}</small>
                                        @else
                                            <button type="button" class="tap cursor-pointer font-semibold text-slate-900 underline" data-rec-open="member" data-action="{{ route('family-money.settings', $member) }}" data-name="{{ $member->name }}" data-values="{{ $memberValues($member) }}" aria-label="Set what {{ $member->name }} started with">Set amount</button>
                                        @endif
                                    </td>
                                    <td class="rc-num" data-l="Taken"><span>{{ $money($row['taken']) }}</span>@foreach($row['takenFrom'] as $name => $amount)<small>{{ $name }} {{ $money($amount) }}</small>@endforeach</td>
                                    <td class="rc-num" data-l="Given"><span>{{ $money($row['given']) }}</span>@foreach($row['givenTo'] as $name => $amount)<small>{{ $name }} {{ $money($amount) }}</small>@endforeach</td>
                                    <td class="rc-num" data-l="Spent"><span>{{ $money($row['spent']) }}</span></td>
                                    <td class="rc-num" data-l="In hand">
                                        @if($row['isSet'])
                                            <button type="button" class="tap cursor-pointer font-bold underline decoration-slate-300 underline-offset-4 hover:decoration-slate-900 {{ $row['inHand'] < 0 ? 'text-rose-700' : 'text-slate-900' }}" data-rec-open="hand" data-action="{{ route('family-money.in-hand', $member) }}" data-name="{{ $member->name }}" data-values="{{ $handValues($row['inHand']) }}" aria-label="{{ $member->name }} has {{ $money($row['inHand']) }}. Correct it">{{ $money($row['inHand']) }}</button>
                                            @if($row['corrected'] !== 0.0)<small>Corrected {{ $row['corrected'] > 0 ? '+' : '' }}{{ $money($row['corrected']) }}</small>@endif
                                        @else
                                            <button type="button" class="tap cursor-pointer font-semibold text-slate-900 underline" data-rec-open="hand" data-action="{{ route('family-money.in-hand', $member) }}" data-name="{{ $member->name }}" data-values="{{ $handValues(null) }}" aria-label="Set what {{ $member->name }} has now">Set amount</button>
                                        @endif
                                    </td>
                                    <td class="rc-act">
                                        <x-row-actions label="More">
                                            <x-action-item data-rec-open="move" :data-action="route('family-moves.store')" :data-name="$member->name.' gave money'" :data-values="$moveValues(['from' => (string) $member->id])">{{ $member->name }} gave money</x-action-item>
                                            <x-action-item data-rec-open="move" :data-action="route('family-moves.store')" :data-name="$member->name.' took money'" :data-values="$moveValues(['to' => (string) $member->id])">{{ $member->name }} took money</x-action-item>
                                            <x-action-item data-rec-open="hand" :data-action="route('family-money.in-hand', $member)" :data-name="$member->name" :data-values="$handValues($row['isSet'] ? $row['inHand'] : null)">{{ $row['isSet'] ? 'Correct money in hand' : 'Set money in hand' }}</x-action-item>
                                            <x-action-item :href="route('family-money.show', $member)">See every line</x-action-item>
                                            <x-action-item data-rec-open="member" :data-action="route('family-money.settings', $member)" :data-name="$member->name" :data-values="$memberValues($member)">Settings</x-action-item>
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <p class="text-sm text-slate-500">Spent is what they paid in Personal expenses, for anyone. Press the amount in hand to correct it, on any day.</p>

            @if($unknown->isNotEmpty())
                <section class="rc-card" aria-labelledby="family-unknown">
                    <div class="rc-card-head"><h2 id="family-unknown">Names that are no family member</h2><p>They paid personal expenses, but no balance counts them.</p></div>
                    <ul class="divide-y divide-slate-100">
                        @foreach($unknown as $name)
                            <li class="px-4 py-3 sm:px-5">
                                <form method="POST" action="{{ route('family-money.name') }}" class="flex flex-wrap items-center gap-3">
                                    @csrf
                                    <input type="hidden" name="name" value="{{ $name['name'] }}">
                                    <p class="min-w-0 flex-1 basis-full text-sm sm:basis-48"><b class="text-slate-900 [overflow-wrap:anywhere]">{{ $name['name'] }}</b><span class="block text-slate-500">{{ $name['count'] }} {{ $name['count'] === 1 ? 'entry' : 'entries' }}, {{ $money($name['total']) }}</span></p>
                                    <select name="member" data-native required aria-label="Who is {{ $name['name'] }}?" class="bulk-field min-w-0 flex-1 basis-44 sm:max-w-60">
                                        <option value="new">Add as a new member</option>
                                        @foreach($members as $member)
                                            <option value="{{ $member->id }}">This is {{ $member->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="bulk-btn">Save</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif

        @if($tab === 'moves' && $members->isNotEmpty())
            <section class="rc-card" aria-label="Money moves">
                @if($moves->isEmpty())
                    <p class="p-8 text-center text-sm text-slate-500">No money moves yet. Add one when cash goes from one person to another.</p>
                @else
                    <div class="rc-scroll">
                        <table class="rc">
                            <thead><tr><th class="rc-w-date">Date</th><th>Who</th><th class="rc-w-next">Details</th><th class="rc-num rc-w-m">Amount</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach($moves as $move)
                                    @php
                                        $who = $move->giver().' → '.$move->taker();
                                        $left = $move->notGivenBack();
                                        $hasIncome = $move->income || $move->givenBack->contains(fn ($back) => $back->income_id !== null);
                                        $hasExpense = $move->expense || $move->givenBack->contains(fn ($back) => $back->expense_id !== null);
                                        $goesToo = collect([$move->givenBack->isNotEmpty() ? 'What was given back is deleted too.' : null, $hasIncome ? 'The income made from it goes too.' : null, $hasExpense ? 'The expense made from it goes too.' : null])->filter()->implode(' ');
                                        $values = $moveValues([
                                            'returns_move_id' => $move->returns_move_id ?? '', 'from' => $idOf($move, 'from'), 'to' => $idOf($move, 'to'), 'amount' => (float) $move->amount, 'date' => $move->date->toDateString(),
                                            'payment_method' => $move->payment_method, 'is_linked' => $move->income !== null || $move->expense !== null, 'category_id' => $move->expense?->category_id ?? '', 'notes' => $move->notes ?? '',
                                        ]);
                                    @endphp
                                    <tr>
                                        <td data-l="Date"><span>{{ $move->date->format('d M Y') }}</span></td>
                                        <td class="rc-name" data-under="{{ $money((float) $move->amount) }}"><span>{{ $who }}</span>@if($move->notes)<small>{{ $move->notes }}</small>@endif</td>
                                        <td data-l="Details">
                                            <span>{{ $move->payment_method }}</span>
                                            @if($move->returnsMove)<small>Gives back {{ $money((float) $move->returnsMove->amount) }} of {{ $move->returnsMove->date->format('d M Y') }}</small>@endif
                                            @if($move->givenBack->isNotEmpty())<small>{{ $left > 0 ? $money($left).' not given back yet' : 'All given back' }}</small>@endif
                                            @if($move->income)<small>In my Income</small>@endif
                                            @if($move->expense)<small>In my normal expenses</small>@endif
                                        </td>
                                        <td class="rc-num" data-l="Amount"><b>{{ $money((float) $move->amount) }}</b></td>
                                        <td class="rc-act">
                                            <x-row-actions label="More">
                                                @if(! $move->is_from_outside && $move->returns_move_id === null && $left > 0)
                                                    <x-action-item data-rec-open="move" :data-action="route('family-moves.store')" :data-name="$move->taker().' gives back to '.$move->giver()" :data-values="$moveValues(['returns_move_id' => $move->id, 'from' => $idOf($move, 'to'), 'to' => $idOf($move, 'from'), 'amount' => $left, 'payment_method' => $move->payment_method])">Give back</x-action-item>
                                                @endif
                                                <x-action-item data-rec-open="move" :data-action="route('family-moves.update', $move)" :data-name="$move->returns_move_id ? $who : 'Edit money move'" :data-values="$values">Edit</x-action-item>
                                                <x-action-item :action="route('family-moves.destroy', $move)" method="DELETE" danger :ask="[
                                                    'title' => 'Delete '.$who.', '.$money((float) $move->amount).'?', 'field' => 'confirmed',
                                                    'message' => $goesToo ?: 'The balances are worked out again without it.',
                                                    'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It cannot be brought back.', 'tone' => 'danger']],
                                                ]">Delete</x-action-item>
                                            </x-row-actions>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($moves->hasPages())<div class="border-t border-slate-100 p-4">{{ $moves->links() }}</div>@endif
                @endif
            </section>
        @endif

        @if($tab === 'who' && $members->isNotEmpty())
            <section class="rc-card" aria-label="Who gave whom">
                @if($who['pairs']->isEmpty())
                    <p class="p-8 text-center text-sm text-slate-500">No money moves yet.</p>
                @else
                    <div class="rc-scroll">
                        <table class="w-full whitespace-nowrap text-sm">
                            <thead><tr class="border-b border-slate-200 bg-slate-50 text-right text-xs font-bold text-slate-500"><th class="px-4 py-2.5 text-left">Given by</th>@foreach($who['takers'] as $taker)<th class="px-4 py-2.5">to {{ $taker }}</th>@endforeach<th class="px-4 py-2.5">Total</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 tabular-nums">
                                @foreach($who['givers'] as $giver => $totals)
                                    <tr class="text-right text-slate-700"><th class="px-4 py-3 text-left font-bold text-slate-900">{{ $giver }}</th>@foreach($who['takers'] as $taker)<td class="px-4 py-3">@if($totals->has($taker)){{ $money($totals[$taker]) }}@php $count = $who['pairs']->first(fn (array $pair): bool => $pair['from'] === $giver && $pair['to'] === $taker)['count']; @endphp<small class="block text-slate-500">{{ $count }} {{ $count === 1 ? 'time' : 'times' }}</small>@endif</td>@endforeach<td class="px-4 py-3 font-bold text-slate-900">{{ $money($totals->sum()) }}</td></tr>
                                @endforeach
                                <tr class="bg-slate-50 text-right font-bold text-slate-900"><th class="px-4 py-3 text-left">Total taken</th>@foreach($who['takers'] as $taker)<td class="px-4 py-3">{{ $money((float) $who['givers']->sum(fn ($totals) => $totals[$taker] ?? 0)) }}</td>@endforeach<td class="px-4 py-3">{{ $money((float) $who['pairs']->sum('total')) }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @include('finance.family._dialogs')
    </div>
</x-app-layout>
