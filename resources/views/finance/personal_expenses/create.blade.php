<x-app-layout title="Add Personal Expense">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('personal-expenses.index')" back-label="Back to Personal Expenses" title="Record Personal Expense" />

        <x-expense-form
            kind="personal"
            mode="create"
            form-id="personal-expense-form"
            :action="route('personal-expenses.store')"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :family-members="$familyMembers"
            :my-part-default="$myPartDefault"
            :values="app(\App\Services\ExpenseFormInput::class)->oldValues() ?? $copiedValues ?? ['done_by' => 'Me']"
            :cancel-url="route('personal-expenses.index')"
        />
    </div>
</x-app-layout>
