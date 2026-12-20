{{-- One statement line item. Expects $item, $rowNumber and $statement. --}}
@php
    $itemAmount = $item->netAmount();
    $itemDate = $statement->isNormal() ? $item->date : ($item->date ?? $item->created_at);
    $notCountedReason = $statement->notCountedReason($item);
@endphp
<tr class="hover:bg-slate-50/70 {{ $notCountedReason ? 'bg-slate-50 text-slate-400' : '' }}">
    <td class="py-2 px-4 text-slate-400 font-mono text-[10px] align-top"><input type="checkbox" form="statement-items-form" name="leave_out[]" value="{{ $item->id }}" class="edit-items-only no-print mr-1 align-middle" aria-label="Leave out">{{ $rowNumber }}</td>
    <td class="py-2 px-4 font-mono text-slate-600 whitespace-nowrap align-top">{{ $itemDate ? \Carbon\Carbon::parse($itemDate)->format('d M') : '-' }}</td>
    <td class="py-2 px-4 align-top" data-under="₹{{ number_format($itemAmount, 2) }}">
        <span class="font-semibold text-slate-900">{{ $item->description ?: ($item->title ?? ($item->category?->name ?? 'Expense Item')) }}</span>
        @if($item->is_approximate)<x-approx-badge />@endif
        @if($notCountedReason)
            <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-slate-200 text-slate-600">{{ $notCountedReason }} · not counted</span>
        @endif
        @if($statement->isPersonal())
            <div class="flex items-center gap-2 mt-1 text-[11px]">
                <span class="font-bold text-pink-700">Done by: {{ $item->done_by ?: 'Me' }}</span>
                @if(!empty($item->done_to))
                    <span class="text-slate-400">&bull;</span>
                    <span class="font-medium text-slate-600">Done to: <strong class="font-bold text-slate-800">{{ $item->done_to }}</strong></span>
                @endif
            </div>
        @endif
        @if(!empty($item->notes))
            @php
                $rawNotes = $item->notes;
                $formattedNotes = e($rawNotes);

                $friendContributions = [];
                if ($statement->isNormal()) {
                    if ($item->relationLoaded('friendSplits') && $item->friendSplits->isNotEmpty()) {
                        foreach ($item->friendSplits as $s) {
                            if ((float) $s->paid_by_friend_amount > 0 && $s->friend?->name) {
                                $friendContributions[$s->friend->name] = (float) $s->paid_by_friend_amount;
                            }
                        }
                    }
                    if (empty($friendContributions) && $item->relationLoaded('friendSplit') && $item->friendSplit?->friend?->name) {
                        if ((float) $item->friendSplit->paid_by_friend_amount > 0) {
                            $friendContributions[$item->friendSplit->friend->name] = (float) $item->friendSplit->paid_by_friend_amount;
                        }
                    }
                    if (empty($friendContributions) && $item->relationLoaded('paidByFriend') && $item->paidByFriend?->name) {
                        $friendContributions[$item->paidByFriend->name] = (float) $item->totalAmount();
                    }
                    if (empty($friendContributions) && !empty($item->paid_by) && $item->paid_by !== 'Me') {
                        $friendContributions[$item->paid_by] = (float) $item->totalAmount();
                    }
                }

                if (preg_match('/Friend\(s\)\s*paid:\s*(?:₹|Rs\.?)?\s*([0-9.,]+)/i', $rawNotes, $matches)) {
                    $amountVal = $matches[1];
                    if (!empty($friendContributions)) {
                        $friendStr = collect($friendContributions)
                            ->map(fn($amt, $name) => '<strong class="font-bold text-slate-900 statement-friend-paid">' . e($name) . ':</strong> ₹' . number_format($amt, 2))
                            ->implode(', ');
                    } else {
                        $fallbackName = (!empty($item->paid_by) && $item->paid_by !== 'Me') ? $item->paid_by : 'Friend';
                        $friendStr = '<strong class="font-bold text-slate-900 statement-friend-paid">' . e($fallbackName) . ':</strong> ₹' . $amountVal;
                    }
                    $formattedNotes = preg_replace('/Friend\(s\)\s*paid:\s*(?:₹|Rs\.?)?\s*[0-9.,]+/i', $friendStr, $formattedNotes);
                } else {
                    $formattedNotes = preg_replace_callback('/([A-Za-z0-9\s]+):\s*(₹\s*[0-9.,]+)/', function($m) {
                        $label = trim($m[1]);
                        if (strcasecmp($label, 'Total bill') === 0 || strcasecmp($label, 'Payment breakdown') === 0) {
                            return $m[0];
                        }
                        if (strcasecmp($label, 'You paid') === 0) {
                            return '<span class="text-slate-600">' . $label . ':</span> ' . $m[2];
                        }
                        return '<strong class="font-bold text-slate-900 statement-friend-paid">' . e($label) . ':</strong> ' . $m[2];
                    }, $formattedNotes);
                }
            @endphp
            <span class="row-note block text-[11px] text-slate-500 italic mt-0.5">{!! $formattedNotes !!}</span>
        @endif
        @if($statement->isNormal() && $item->relationLoaded('friendSplits'))
            @foreach($item->friendSplits->filter(fn ($split) => (float) $split->paid_by_friend_amount > 0 && filled($split->payment_method)) as $split)
                <span class="block text-[11px] text-slate-500 mt-0.5"><strong>{{ $split->friend?->name ?? 'Payer' }}</strong> paid via {{ $split->payment_method }}</span>
            @endforeach
        @elseif($statement->isNormal() && $item->relationLoaded('friendSplit') && (float) $item->friendSplit?->paid_by_friend_amount > 0 && filled($item->friendSplit?->payment_method))
            <span class="block text-[11px] text-slate-500 mt-0.5"><strong>{{ $item->friendSplit->friend?->name ?? 'Payer' }}</strong> paid via {{ $item->friendSplit->payment_method }}</span>
        @endif
    </td>
    <td class="py-2 px-4 align-top">
        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 whitespace-nowrap">{{ $item->category?->label ?? 'No category' }}</span>
        <span class="block text-[10px] text-slate-500 mt-0.5 whitespace-nowrap">{{ $item->payment_method ?: 'Cash' }}</span>
    </td>
    <td class="py-2 px-4 text-right font-bold whitespace-nowrap align-top {{ $notCountedReason ? 'text-slate-400 line-through' : 'text-slate-900' }}">
        ₹{{ number_format($itemAmount, 2) }}
        @if($item->moneyBackTotal() > 0)
            <span class="block text-[9px] font-normal text-slate-500 no-underline">cost ₹{{ number_format($item->totalAmount(), 2) }} − ₹{{ number_format($item->moneyBackTotal(), 2) }} back</span>
        @endif
        @if($itemAmount <= 0 && $item->moneyBackTotal() <= 0 && $statement->isNormal())
            @php $paidBy = $item->paidByFriend?->name ?? $item->friendSplits?->first()?->friend?->name ?? $item->friendSplit?->friend?->name; @endphp
            <span class="block text-[9px] font-normal text-slate-500 no-underline">{{ $paidBy ? 'Paid by '.$paidBy : 'Paid by friend' }}</span>
        @endif
    </td>
</tr>
