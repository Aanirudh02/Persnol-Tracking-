<x-app-layout title="Record Money Received">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('income.index')" back-label="Back to Income" title="Record Money Received" subtitle="Pocket money, salary, money a friend returned, or other income." />

        @include('finance.income._form', ['formId' => 'add-income-form', 'action' => route('income.store'), 'prefill' => $prefill])
    </div>
</x-app-layout>
