@php
    $isDebt = $item->type === 'debt';
    $personName = $row['friend']?->name ?? 'Friend';
    $leftText = '₹'.number_format($item->remaining(), 2);
    $facts = collect([
        $item->payment_method,
        $item->location,
        $item->due_date ? 'Due '.$item->due_date->format('d M Y') : null,
        in_array($item->status, ['paid_late', 'failed_to_pay'], true) ? $item->statusLabel() : null,
        $item->is_settled_discounted
            ? ((float) $item->amount_paid <= 0 ? 'Settled without paying, ₹' : 'Settled with a discount, ₹').number_format((float) $item->settled_discount_amount, 2).' forgiven'
            : null,
    ])->filter();
    $monthly = $item->isPaidMonthly() ? $item->monthlyProgress() : null;
    $linkedForDelete = collect()
        ->concat($item->linkedExpenses->map(fn ($record) => ['label' => 'Expense #'.$record->id.' · '.$record->description, 'detail' => '₹'.number_format($record->totalAmount(), 2)]))
        ->concat($item->linkedPersonalExpenses->map(fn ($record) => ['label' => 'Personal expense #'.$record->id.' · '.$record->description, 'detail' => '₹'.number_format((float) $record->amount, 2)]))
        ->concat($item->linkedIncomes->map(fn ($record) => ['label' => 'Income #'.$record->id.' · '.($record->description ?: $record->source), 'detail' => '₹'.number_format((float) $record->amount, 2)]))
        ->values();
    $deleteChoice = $linkedForDelete->isNotEmpty()
        ? [
            'title' => 'Delete this '.$item->type.'?',
            'message' => ucfirst($item->type).' #'.$item->id.' and its '.$item->payments->count().' payment(s) will be removed. It is linked to:',
            'lines' => $linkedForDelete->all(),
            'field' => 'delete_linked_expense',
            'choices' => [
                ['value' => '0', 'label' => 'Delete '.$item->type.' only', 'detail' => 'The linked records stay, no longer linked.', 'tone' => 'neutral'],
                ['value' => '1', 'label' => 'Delete '.$item->type.' and linked records', 'detail' => 'Also deletes the '.$linkedForDelete->count().' record(s) above.', 'tone' => 'danger'],
            ],
        ]
        : [
            'title' => 'Delete this '.$item->type.'?',
            'message' => ucfirst($item->type).' #'.$item->id.' and its '.$item->payments->count().' payment(s) will be removed. Nothing else is linked to it.',
            'field' => 'delete_linked_expense',
            'choices' => [['value' => '0', 'label' => 'Delete '.$item->type, 'detail' => '₹'.number_format((float) $item->amount, 2).' · '.$personName, 'tone' => 'danger']],
        ];
    $canFileNormal = ! ($item->linked_expense_id && $item->linkedExpense);
    $canFilePersonal = ! $isDebt && ! ($item->linked_personal_expense_id && $item->linkedPersonalExpense);
    $canFileIncome = $isDebt && $item->remaining() > 0;
@endphp
<div class="space-y-3" data-panels>
    <x-saved-note :text="$item->notes" />
    @if($facts->isNotEmpty())
        <p class="text-sm text-slate-600">{{ $facts->implode(' · ') }}</p>
    @endif

    @if($monthly)
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-700">
            <span class="lg-pill bg-slate-200 text-slate-800">{{ $monthly['paid'] }} of {{ $monthly['total'] }} paid</span>
            <span>₹{{ number_format((float) $item->monthly_amount, 2) }} each month · next</span> <x-recurring.due :date="$item->nextMonthlyDate()" />
        </p>
    @endif

    {{-- What this entry is recorded as --}}
    @if($item->linked_expense_id || $item->linked_personal_expense_id)
        <div class="flex flex-col items-start gap-1.5 text-xs font-semibold">
            @if($item->linked_expense_id)
                @if($item->linkedExpense)
                    <a href="{{ route('expenses.show', $item->linkedExpense) }}" class="rounded-xl border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-emerald-800 hover:underline [overflow-wrap:anywhere]">Recorded as normal expense: {{ $item->linkedExpense->description }}, ₹{{ number_format((float) $item->linkedExpense->amount, 2) }} ({{ $item->linkedExpense->payment_method ?: 'Cash' }}, {{ $item->linkedExpense->date->format('d M Y') }}){{ $item->linkedExpense->is_closed ? ' · Expense settled' : '' }}</a>
                @else
                    <span class="rounded-xl border border-rose-300 bg-rose-50 px-2.5 py-1.5 text-rose-800">Linked normal expense #{{ $item->linked_expense_id }} was deleted.</span>
                @endif
            @endif
            @if($item->linked_personal_expense_id)
                @if($item->linkedPersonalExpense)
                    <a href="{{ route('personal-expenses.show', $item->linkedPersonalExpense) }}" class="rounded-xl border border-purple-200 bg-purple-50 px-2.5 py-1.5 text-purple-800 hover:underline [overflow-wrap:anywhere]">Recorded as personal expense: {{ $item->linkedPersonalExpense->description }}, ₹{{ number_format((float) $item->linkedPersonalExpense->amount, 2) }} ({{ $item->linkedPersonalExpense->date->format('d M Y') }})</a>
                @else
                    <span class="rounded-xl border border-rose-300 bg-rose-50 px-2.5 py-1.5 text-rose-800">Linked personal expense #{{ $item->linked_personal_expense_id }} was deleted.</span>
                @endif
            @endif
        </div>
    @endif

    @include('finance.ledger._boxes')

    <div class="flex flex-wrap gap-2">
        @if($item->remaining() > 0)
            <x-row-actions label="Settle" :title="'Settle, '.$leftText.' left'">
                @if($isDebt)
                    <x-action-item data-panel-open="close-debt-{{ $item->id }}" note="Adds the last payment and an income">Paid in full ({{ $leftText }})</x-action-item>
                @else
                    <x-action-item data-panel-open="close-credit-{{ $item->id }}" note="Adds the last payment and an expense">Paid in full ({{ $leftText }})</x-action-item>
                @endif
                <x-action-item data-panel-open="settle-discount-{{ $item->id }}" note="Part is paid, the rest is forgiven">Settle with a discount</x-action-item>
                <x-action-item data-panel-open="settle-nopay-{{ $item->id }}" :note="$leftText.' is waived'">Settle without paying</x-action-item>
            </x-row-actions>
        @endif

        @if($canFileNormal || $canFilePersonal || $canFileIncome)
            <x-row-actions label="File as">
                @if($canFileNormal)
                    <x-action-item data-panel-open="record-expense-{{ $item->id }}" :note="$isDebt ? 'The money I gave' : 'What I paid back'">Normal expense</x-action-item>
                @endif
                @if($canFilePersonal)
                    <x-action-item data-panel-open="record-personal-expense-{{ $item->id }}" note="Goes to Personal Expenses">Personal expense</x-action-item>
                @endif
                @if($canFileIncome)
                    <x-action-item data-panel-open="record-income-{{ $item->id }}" note="Money I got back, all or part">Income</x-action-item>
                @endif
            </x-row-actions>
        @endif

        <a href="{{ route('credits.edit', $item) }}" class="ra-btn">Edit</a>
        <form action="{{ route('credits.destroy', $item) }}" method="POST" data-link-choice="{{ json_encode($deleteChoice) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="ra-btn is-danger">Delete</button>
        </form>
    </div>

    @include('finance.credits._action_forms')

    @if($item->payments->isNotEmpty() || $item->remaining() > 0)
        @include('finance.credits._payments')
    @endif
</div>
