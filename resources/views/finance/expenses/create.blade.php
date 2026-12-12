<x-app-layout title="Add Expense">
    @php
        $snacks = $categories->first(fn ($category) => strcasecmp($category->name, 'Snacks') === 0);
        $values = app(\App\Services\ExpenseFormInput::class)->oldValues() ?? [
            'category_id' => $snacks?->id ?? $categories->first()?->id,
            'log_fuel' => true,
        ];
    @endphp
    <div class="mx-auto max-w-3xl space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <a href="{{ route('expenses.index') }}" class="text-sm font-semibold text-slate-600 hover:underline">&larr; Back to Expenses</a>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Record New Expense</h1>
            </div>
            <a href="{{ route('settings.index') }}#categories" class="text-[11px] font-semibold text-indigo-600 hover:underline">Manage categories</a>
        </div>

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
        />
    </div>
</x-app-layout>
