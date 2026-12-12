<x-app-layout title="Add Personal Expense">
    <div class="mx-auto max-w-3xl space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <a href="{{ route('personal-expenses.index') }}" class="text-sm font-semibold text-slate-600 hover:underline">&larr; Back to Personal Expenses</a>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Record Personal Expense</h1>
            </div>
            <a href="{{ route('settings.index') }}#categories" class="text-[11px] font-semibold text-indigo-600 hover:underline">Manage categories</a>
        </div>

        <x-expense-form
            kind="personal"
            mode="create"
            form-id="personal-expense-form"
            :action="route('personal-expenses.store')"
            :categories="$categories"
            :payment-methods="$paymentMethods"
            :family-members="$familyMembers"
            :values="app(\App\Services\ExpenseFormInput::class)->oldValues() ?? ['done_by' => 'Me']"
            :cancel-url="route('personal-expenses.index')"
        />
    </div>
</x-app-layout>
