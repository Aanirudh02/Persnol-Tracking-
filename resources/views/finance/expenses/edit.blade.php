<x-app-layout title="Edit Expense">
    @php
        $formInput = app(\App\Services\ExpenseFormInput::class);
        $values = $formInput->oldValues() ?? $formInput->valuesOf($expense);
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('expenses.show', $expense)" back-label="Back to expense" :title="'Edit Expense #'.$expense->id" subtitle="Changes are recorded in the audit trail." />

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
