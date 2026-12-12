<x-app-layout title="Edit Personal Expense">
    @php
        // A line shows what was given: what it really paid plus the change that came back on it
        $lines = $expense->paymentLines->map(fn ($line) => [
            'amount' => number_format((float) $line->amount + (float) $line->change_received, 2, '.', ''),
            'payment_method' => $line->payment_method,
            'change' => (float) $line->change_received > 0 ? number_format((float) $line->change_received, 2, '.', '') : '',
        ])->values()->all();
        $values = app(\App\Services\ExpenseFormInput::class)->oldValues() ?? [
            'amount' => $expense->amount,
            'gst_amount' => (float) $expense->gst_amount > 0 ? number_format((float) $expense->gst_amount, 2, '.', '') : null,
            'description' => $expense->description ?? '',
            'category_id' => $expense->category_id ?? '',
            'payment_method' => $lines !== [] ? 'Split' : $expense->payment_method,
            'change_received' => $lines !== [] ? null : $expense->change_received,
            'change_method' => $expense->change_method ?? '',
            'lines' => $lines,
            'date' => $expense->date?->toDateString(),
            'time' => $expense->time ? substr($expense->time, 0, 5) : null,
            'notes' => $expense->notes ?? '',
            'done_by' => $expense->done_by ?: 'Me',
            'done_to' => $expense->done_to ?? '',
            'record_as_normal_expense' => (bool) $expense->expense_id,
        ];
        $linked = $expense->credit_debt_id
            ? [['label' => 'Credit #'.$expense->credit_debt_id.' (repayment filed as this expense)', 'url' => route('credits.edit', $expense->credit_debt_id)]]
            : [];
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <div>
            <a href="{{ route('personal-expenses.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Personal Expenses</a>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Edit Personal Expense #{{ $expense->id }}</h1>
        </div>

        <x-expense-form
            kind="personal"
            mode="edit"
            form-id="personal-expense-form"
            :action="route('personal-expenses.update', $expense)"
            method="PUT"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :family-members="$familyMembers"
            :record="$expense"
            :values="$values"
            :cancel-url="route('personal-expenses.show', $expense)"
        >
            <x-slot:receipt>
                @if($expense->receipt_image)
                    <a href="{{ \App\Services\CloudinaryService::url($expense->receipt_image) }}" target="_blank" rel="noopener" class="mt-2 inline-block text-xs font-semibold text-pink-700 underline">View current receipt</a>
                @endif
                @if($expense->attachments->filter(fn ($attachment) => $attachment->url)->isNotEmpty())
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach($expense->attachments->filter(fn ($attachment) => $attachment->url) as $attachment)
                            <label class="block">
                                <img src="{{ $attachment->url }}" alt="Saved photo" loading="lazy" data-lightbox-img="{{ $attachment->url }}" class="h-16 w-16 rounded-lg border border-slate-200 object-cover cursor-zoom-in">
                                <span class="mt-1 flex items-center gap-1 text-[10px] text-rose-600"><input type="checkbox" name="remove_attachment_ids[]" value="{{ $attachment->id }}"> Remove</span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </x-slot:receipt>
        </x-expense-form>
    </div>

    <x-linked-sync-prompt form-id="personal-expense-form" :linked="$linked" target-label="the linked credit" />
</x-app-layout>
