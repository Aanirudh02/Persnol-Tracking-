<x-app-layout title="Add Expense">
    @php
        // No category is picked for you: open the list with Enter and pick one
        $values = app(\App\Services\ExpenseFormInput::class)->oldValues() ?? $copiedValues ?? [
            'log_fuel' => true,
        ];
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('expenses.index')" back-label="Back to Expenses" title="Record New Expense" />

        <x-expense-form
            kind="normal"
            mode="create"
            form-id="expense-form"
            :action="route('expenses.store')"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :friends="$friends"
            :parents="$parents"
            :fuel-vehicles="$fuelVehicles"
            :default-fuel-vehicle="$defaultFuelVehicle"
            :values="$values"
            :cancel-url="route('expenses.index')"
        />
    </div>
</x-app-layout>
