<x-app-layout title="Approximation">
    @php
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $keyOf = fn ($expense): string => \App\Services\ApproximateExpenseService::bookOf($expense).'-'.$expense->id;
        $realUrl = fn ($expense, string $book): string => route($book === 'personal' ? 'personal-expenses.create' : 'expenses.create', ['approx' => $keyOf($expense)]);
    @endphp
    <div class="space-y-5" data-recurring>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Approximation</h1>
                <p class="text-sm text-slate-500">Expenses you don't know the exact amount of. They count in your totals as "Approx" until you make them real.</p>
            </div>
            <a href="{{ route('approximations.create') }}" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">+ Add approximate</a>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="rc-stat"><p>Normal, about</p><b>{{ $money($normalTotal) }}</b></div>
            <div class="rc-stat"><p>Personal, about</p><b>{{ $money($personalTotal) }}</b></div>
        </div>

        <section class="rc-card" aria-label="Waiting for the real amount">
            <div class="rc-card-head"><h2>Waiting for the real amount</h2></div>
            @if($waiting->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing here. Add an expense when you only know about how much it was.</p>
            @else
                <table class="rc rc-up">
                    <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-w-l">Kind</th><th class="rc-num rc-w-m">Amount</th><th class="rc-w-act2"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach($waiting as $expense)
                            @php
                                $book = \App\Services\ApproximateExpenseService::bookOf($expense);
                                $other = $book === 'normal' ? 'personal' : 'normal';
                                $name = $expense->description ?: 'Expense';
                            @endphp
                            <tr>
                                <td data-l="Date"><span>{{ $expense->date->format('d M Y') }}</span></td>
                                <td class="rc-name">
                                    <span>{{ $name }}</span>
                                    <small>{{ collect([$expense->category?->label, $expense->payment_method, $expense->notes])->filter()->implode(' · ') }}</small>
                                </td>
                                <td data-l="Kind"><span>{{ ucfirst($book) }}@if($book === 'personal')<small>Paid by {{ $expense->paidByLabel() }}{{ match ($expense->myPartChoice()) { 'adjustment' => ', as an adjustment', 'expense' => ', also a normal expense', default => '' } }}</small>@endif</span></td>
                                <td class="rc-num" data-l="Amount"><b>about {{ $money($expense->totalAmount()) }}</b></td>
                                <td class="rc-act">
                                    <div class="rc-do">
                                        <a href="{{ $realUrl($expense, $book) }}" class="ra-btn" aria-label="Make it real: {{ $name }}">Make it real</a>
                                        <x-row-actions label="More" :title="$name">
                                            <x-action-item :href="$realUrl($expense, $other)" :note="'Now '.$book.'. You pick the category again'">Make it real as {{ $other }}</x-action-item>
                                            <x-action-item :href="route('approximations.edit', $keyOf($expense))">Edit</x-action-item>
                                            <x-action-item :action="route('approximations.destroy', $keyOf($expense))" method="DELETE" danger :ask="[
                                                'title' => 'Delete '.$name.'?', 'message' => 'About '.$money($expense->totalAmount()).' leaves your totals.', 'field' => 'confirmed',
                                                'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It cannot be brought back.', 'tone' => 'danger']],
                                            ]">Delete</x-action-item>
                                        </x-row-actions>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @if($done->isNotEmpty())
            <section class="rc-card" aria-label="Made real">
                <div class="rc-card-head"><h2>Made real</h2><p>The last {{ $done->count() === 1 ? 'one' : $done->count() }}</p></div>
                <table class="rc rc-up">
                    <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-num rc-w-m">Approx</th><th class="rc-num rc-w-m">Actual</th><th class="rc-num rc-w-l">Difference</th></tr></thead>
                    <tbody>
                        @foreach($done as $expense)
                            @php
                                $book = \App\Services\ApproximateExpenseService::bookOf($expense);
                                $difference = round($expense->totalAmount() - (float) $expense->approx_amount, 2);
                            @endphp
                            <tr>
                                <td data-l="Date"><span>{{ $expense->date->format('d M Y') }}</span></td>
                                <td class="rc-name">
                                    <a href="{{ route($book === 'personal' ? 'personal-expenses.show' : 'expenses.show', $expense) }}">{{ $expense->description ?: 'Expense' }}</a>
                                    <small>{{ ucfirst($book) }}{{ $expense->category ? ' · '.$expense->category->label : '' }}</small>
                                </td>
                                <td class="rc-num" data-l="Approx"><span>{{ $money((float) $expense->approx_amount) }}</span></td>
                                <td class="rc-num" data-l="Actual"><b>{{ $money($expense->totalAmount()) }}</b></td>
                                <td class="rc-num" data-l="Difference"><span>{{ $difference === 0.0 ? 'Exact' : $money(abs($difference)).($difference > 0 ? ' more' : ' less') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    </div>
</x-app-layout>
