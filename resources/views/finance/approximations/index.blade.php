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
            <a href="{{ route('approximations.create', array_filter(['book' => $book])) }}" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">+ Add approximate</a>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div class="rc-stat"><p>Normal, about</p><b>{{ $money($normalTotal) }}</b></div>
            <div class="rc-stat"><p>Personal, about</p><b>{{ $money($personalTotal) }}</b></div>
        </div>

        <nav class="scroll-tabs" aria-label="Kind">
            @foreach(['' => 'All', 'personal' => 'Personal', 'normal' => 'Normal'] as $key => $label)
                @php $isOn = (string) $book === $key; @endphp
                <a href="{{ route('approximations.index', array_filter(['book' => $key])) }}" @class(['ct-tab', 'is-on' => $isOn]) @if($isOn) aria-current="page" @endif><span>{{ $label }}</span> <small>{{ $key === '' ? $counts->sum() : $counts->get($key, 0) }}</small></a>
            @endforeach
        </nav>

        <section class="rc-card" aria-label="Waiting for the real amount">
            <div class="rc-card-head"><h2>Waiting for the real amount</h2></div>
            @if($waiting->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing here. Add an expense when you only know about how much it was.</p>
            @else
                {{-- The same columns as the Expenses and Personal expenses lists --}}
                <div class="overflow-x-auto">
                    <table class="xr w-full text-left text-xs">
                        <thead class="border-b border-slate-200 bg-slate-50 font-semibold uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="px-4 py-3.5">Date</th>
                                <th class="px-4 py-3.5">Description</th>
                                <th class="px-4 py-3.5">Category</th>
                                <th class="px-4 py-3.5">Amount</th>
                                <th class="px-4 py-3.5">Method</th>
                                <th class="px-4 py-3.5">Paid by</th>
                                <th class="px-4 py-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($waiting as $expense)
                                @php
                                    $kind = \App\Services\ApproximateExpenseService::bookOf($expense);
                                    $other = $kind === 'normal' ? 'personal' : 'normal';
                                    $name = $expense->description ?: 'Expense';
                                    $myPart = $kind === 'personal' ? match ($expense->myPartChoice()) { 'adjustment' => 'as an adjustment', 'expense' => 'also a normal expense', default => null } : null;
                                @endphp
                                <tr class="transition hover:bg-slate-50/70">
                                    <td class="xr-date whitespace-nowrap px-4 py-3 font-mono text-slate-600">{{ $expense->date->format('d M Y') }}<span class="block text-[10px] text-slate-400">{{ $expense->time }}</span></td>
                                    <td class="xr-desc px-4 py-3" data-under="about {{ $money($expense->totalAmount()) }}">
                                        <span class="font-semibold text-slate-900">{{ $name }}</span>
                                        @if($book === null)<span class="block text-[11px] text-slate-500">{{ ucfirst($kind) }}</span>@endif
                                        @if($expense->notes)<span class="block text-[11px] text-slate-500">{{ $expense->notes }}</span>@endif
                                    </td>
                                    <td class="xr-cat px-4 py-3"><x-category-badge :category="$expense->category" /></td>
                                    <td class="xr-amount whitespace-nowrap px-4 py-3 text-sm font-bold {{ $kind === 'personal' ? 'text-pink-600' : 'text-rose-600' }}">about {{ $money($expense->totalAmount()) }}</td>
                                    <td class="xr-method px-4 py-3 text-slate-600">{{ $expense->payment_method ?: 'Cash' }}</td>
                                    <td class="xr-who px-4 py-3 text-slate-600">
                                        {{ $kind === 'personal' ? $expense->paidByLabel() : $expense->paid_by }}
                                        @if($myPart)<span class="block text-[11px] text-slate-500">{{ $myPart }}</span>@endif
                                    </td>
                                    <td class="xr-act whitespace-nowrap px-4 py-3 text-right">
                                        <div class="rc-do flex-nowrap">
                                            <a href="{{ $realUrl($expense, $kind) }}" class="ra-btn" aria-label="Make it real: {{ $name }}">Make it real</a>
                                            <x-row-actions label="More" :title="$name">
                                                <x-action-item :href="$realUrl($expense, $other)" :note="'Now '.$kind.'. You pick the category again'">Make it real as {{ $other }}</x-action-item>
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
                </div>
            @endif
        </section>

        @if($done->isNotEmpty())
            <section class="rc-card" aria-label="Made real">
                <div class="rc-card-head"><h2>Made real</h2><p>The last {{ $done->count() === 1 ? 'one' : $done->count() }}</p></div>
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-num rc-w-m">Approx</th><th class="rc-num rc-w-m">Actual</th><th class="rc-num rc-w-l">Difference</th></tr></thead>
                        <tbody>
                            @foreach($done as $expense)
                                @php
                                    $kind = \App\Services\ApproximateExpenseService::bookOf($expense);
                                    $difference = round($expense->totalAmount() - (float) $expense->approx_amount, 2);
                                @endphp
                                <tr>
                                    <td data-l="Date"><span>{{ $expense->date->format('d M Y') }}</span></td>
                                    <td class="rc-name">
                                        <a href="{{ route($kind === 'personal' ? 'personal-expenses.show' : 'expenses.show', $expense) }}">{{ $expense->description ?: 'Expense' }}</a>
                                        <small>{{ ucfirst($kind) }}{{ $expense->category ? ' · '.$expense->category->label : '' }}</small>
                                    </td>
                                    <td class="rc-num" data-l="Approx"><span>{{ $money((float) $expense->approx_amount) }}</span></td>
                                    <td class="rc-num" data-l="Actual"><b>{{ $money($expense->totalAmount()) }}</b></td>
                                    <td class="rc-num" data-l="Difference"><span>{{ $difference === 0.0 ? 'Exact' : $money(abs($difference)).($difference > 0 ? ' more' : ' less') }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
