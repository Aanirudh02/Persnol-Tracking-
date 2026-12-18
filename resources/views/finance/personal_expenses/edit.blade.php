<x-app-layout title="Edit Personal Expense">
    @php
        $formInput = app(\App\Services\ExpenseFormInput::class);
        $values = $formInput->oldValues() ?? $formInput->valuesOf($expense);
        $linked = $expense->credit_debt_id
            ? [['label' => 'Credit #'.$expense->credit_debt_id.' (repayment filed as this expense)', 'url' => route('credits.edit', $expense->credit_debt_id)]]
            : [];
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('personal-expenses.show', $expense)" back-label="Back to expense" :title="'Edit Personal Expense #'.$expense->id" />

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
                <x-saved-photos :expense="$expense" />
            </x-slot:receipt>
        </x-expense-form>
    </div>

    <x-linked-sync-prompt form-id="personal-expense-form" :linked="$linked" target-label="the linked credit" />
</x-app-layout>
