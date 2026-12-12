<x-app-layout title="Edit Expense">
    @php
        $splits = $expense->friendSplits->isNotEmpty() ? $expense->friendSplits : ($expense->friendSplit ? collect([$expense->friendSplit]) : collect());
        $payers = $splits->map(fn ($split) => [
            'friend_id' => $split->friend_id,
            'friend_share' => $split->friend_share,
            'paid_by_friend_amount' => $split->paid_by_friend_amount,
            'payment_method' => $split->payment_method,
        ])->values()->all();
        if ($payers === [] && ($expense->split_with_friend_id || $expense->paid_by_friend_id)) {
            $payers = [[
                'friend_id' => $expense->split_with_friend_id ?: $expense->paid_by_friend_id,
                'friend_share' => $expense->split_friend_share,
                'paid_by_friend_amount' => $expense->paid_by_type === 'friend' ? ($originalBillTotal ?: $expense->amount) : 0,
                'payment_method' => null,
            ]];
        }
        // A breakdown line shows what was given; its change comes back off it
        $lines = $expense->hasPaymentBreakdown()
            ? collect($expense->paymentBreakdownAmounts())->map(function ($amount, $method) use ($expense) {
                $change = $expense->changeReceived() > 0 && $expense->changeBackMethod() === $method ? $expense->changeReceived() : null;

                return ['amount' => $change ? $amount + $change : $amount, 'payment_method' => $method, 'change' => $change];
            })->values()->all()
            : [];
        $firstSplit = $splits->first();
        $values = app(\App\Services\ExpenseFormInput::class)->oldValues() ?? [
            'amount' => $originalBillTotal ?? $expense->amount,
            'gst_amount' => (float) $expense->gst_amount > 0 ? $expense->gst_amount : null,
            'description' => $expense->description,
            'category_id' => $expense->category_id,
            'payment_method' => $expense->payment_method,
            'change_received' => $lines === [] ? $expense->change_received : null,
            'change_method' => $expense->change_method,
            'lines' => $lines,
            'payers' => $payers,
            'my_share' => $expense->split_my_share ?? $firstSplit?->my_share,
            'my_paid' => $firstSplit?->paid_by_me_amount > 0
                ? $firstSplit->paid_by_me_amount
                : (($isCombination ?? false) ? $expense->amount : ($expense->paid_by_type === 'me' ? $expense->totalAmount() : 0)),
            'date' => $expense->date->toDateString(),
            'time' => $expense->time ? substr($expense->time, 0, 5) : null,
            'notes' => \App\Models\Expense::withoutPaymentBreakdown($expense->notes),
            'is_voluntary' => (bool) $expense->is_voluntary,
            'is_unlogged' => (bool) $expense->is_unlogged,
        ];
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <div>
            <a href="{{ route('expenses.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Expenses</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Edit Expense #{{ $expense->id }}</h1>
            <p class="text-xs text-slate-500">Changes will be recorded in the audit trail.</p>
        </div>

        <x-expense-form
            kind="normal"
            mode="edit"
            form-id="edit-expense-form"
            :action="route('expenses.update', $expense)"
            method="PUT"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :friends="$friends"
            :record="$expense"
            :values="$values"
            :cancel-url="route('expenses.show', $expense)"
        >
            @if($expense->receipt_image)
                <x-slot:receipt>
                    <button type="button" onclick="window.openImageModal('{{ \App\Services\CloudinaryService::url($expense->receipt_image) }}', 'Receipt: {{ addslashes($expense->description) }}', '₹{{ number_format($expense->amount, 2) }} · {{ $expense->date?->format('d M Y') }}')" class="mt-2 inline-flex items-center gap-1.5 rounded-xl bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">
                        <span>📷</span> View current uploaded receipt
                    </button>
                </x-slot:receipt>
            @endif
        </x-expense-form>
    </div>

    <x-linked-sync-prompt form-id="edit-expense-form" :linked="$creditLinked ?? []" target-label="the linked credit / debt" />
</x-app-layout>
