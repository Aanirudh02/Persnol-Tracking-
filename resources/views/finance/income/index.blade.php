<x-app-layout title="Money Received (Income)">
    <div class="space-y-6">
        <x-money-tabs active="income" />

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Money Received</h1>
                <p class="text-xs text-slate-500">Total recorded: <span class="font-bold text-emerald-600">₹{{ number_format($totalAmount, 2) }}</span></p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('income.create') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-sm flex items-center gap-1.5 self-start transition active:scale-95 cursor-pointer">
                    <span>+</span> Record Income
                </a>
            </div>
        </div>

        <x-filter-box pdf="income" :action="route('income.index')" :dates="$dates" :search="$filters['search']" hint="Search description, source, method or notes"
            :keep="['by' => $tabsBy === 'source' ? 'source' : null, 'tab' => $tab, 'status' => $status]">
            @foreach(['source' => ['Source', 'All sources'], 'payment_method' => ['Payment method', 'All methods']] as $name => [$label, $any])
                <label><span>{{ $label }}</span>
                    <select name="{{ $name }}" data-native class="mc-input">
                        <option value="">{{ $any }}</option>
                        @foreach($choices[$name] as $choice)
                            <option value="{{ $choice }}" @selected(mb_strtolower($choice) === mb_strtolower($filters[$name]))>{{ $choice }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </x-filter-box>

        @php
            $tabUrl = fn (array $changes): string => route('income.index', array_filter([...request()->only(['search', 'source', 'payment_method', 'period', 'month', 'from_date', 'to_date', 'status', 'by', 'tab']), ...$changes], fn ($value): bool => filled($value)));
        @endphp
        <div class="space-y-3">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-semibold text-slate-500">Show tabs by</span>
                <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1" role="group" aria-label="Show tabs by">
                    @foreach(['method' => 'Payment method', 'source' => 'Source'] as $byKey => $byLabel)
                        <a href="{{ $tabUrl(['by' => $byKey === 'source' ? 'source' : null, 'tab' => null]) }}" @if($tabsBy === $byKey) aria-current="true" @endif
                           class="rounded-lg px-3 py-1.5 font-semibold {{ $tabsBy === $byKey ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-50' }}">{{ $byLabel }}</a>
                    @endforeach
                </div>
            </div>
            <nav class="scroll-tabs" aria-label="Income by {{ $tabsBy === 'source' ? 'source' : 'payment method' }}">
                @foreach($tabs as $item)
                    <a href="{{ $tabUrl(['tab' => $item['key']]) }}" @class(['ct-tab', 'is-on' => $item['key'] === $tab]) @if($item['key'] === $tab) aria-current="page" @endif
                       title="{{ $item['count'] }} {{ Str::plural('entry', $item['count']) }}">{{ $item['label'] }} <small>₹{{ number_format($item['total'], fmod($item['total'], 1.0) === 0.0 ? 0 : 2) }}</small></a>
                @endforeach
            </nav>
        </div>

        <nav class="flex flex-wrap items-center gap-2 text-xs" aria-label="Open or closed income">
            @foreach([null => 'All', 'open' => 'Open ('.$statusCounts['open'].')', 'closed' => 'Closed ('.$statusCounts['closed'].')'] as $statusKey => $statusLabel)
                <a href="{{ route('income.index', array_filter(array_merge(request()->except(['status', 'page']), ['status' => $statusKey ?: null]))) }}"
                   @if(($status ?? null) === ($statusKey ?: null)) aria-current="page" @endif
                   class="rounded-full border px-3 py-1 font-semibold {{ ($status ?? null) === ($statusKey ?: null) ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $statusLabel }}</a>
            @endforeach
            <span class="text-slate-400">{{ $periodDays > 0 ? 'Closes by itself after '.$periodDays.' days' : 'Auto-close is off' }} · <a href="{{ route('settings.index') }}#income" class="hover:underline">Settings</a></span>
        </nav>

        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
            @if($incomes->isEmpty())
                <div class="text-center py-16 text-slate-400 text-xs">
                    <span class="text-3xl block mb-2">💵</span>
                    {{ request()->hasAny(['search', 'source', 'payment_method', 'period', 'month', 'from_date', 'to_date']) ? 'No income records found. Try another word or period.' : 'No income records found.' }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200/80 dark:border-slate-800">
                            <tr>
                                <th class="py-3.5 px-4">Date</th>
                                <th class="py-3.5 px-4">Source</th>
                                <th class="py-3.5 px-4">Description</th>
                                <th class="py-3.5 px-4">Amount</th>
                                <th class="py-3.5 px-4">Method</th>
                                <th class="py-3.5 px-4">Allocation / Tally</th>
                                <th class="py-3.5 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($incomes as $inc)
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/40 transition">
                                    <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">{{ $inc->date->format('d M Y') }}</td>
                                    <td class="py-3 px-4 font-bold text-slate-900 dark:text-white" data-under="₹{{ number_format($inc->amount, 2) }}">
                                        {{ $inc->source }}
                                        @if($inc->keep_separate)
                                            <span class="ml-1 inline-flex rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-bold text-violet-700" title="Counts in the Daily Cash Register on its own day only; not carried to the next day">Not carried</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-slate-600 dark:text-slate-400">{{ $inc->description ?? '--' }}<x-image-gallery-button class="ml-1" label="screenshot" :urls="$inc->imageUrls()" :title="'Income: '.($inc->description ?: $inc->source)" :subtitle="'₹'.number_format($inc->amount, 2).' · '.$inc->date->format('d M Y')" /><x-saved-note :text="$inc->notes" /></td>
                                    <td class="py-3 px-4 font-bold text-emerald-600 dark:text-emerald-400 text-sm whitespace-nowrap">₹{{ number_format($inc->amount, 2) }}@if($inc->givenBackTotal() > 0)<span class="block text-[10px] font-semibold text-teal-700">↩ ₹{{ number_format($inc->givenBackTotal(), 2) }} given back · kept ₹{{ number_format($inc->netAmount(), 2) }}</span>@endif</td>
                                    <td class="py-3 px-4 text-slate-600 dark:text-slate-400">{{ $inc->payment_method }}</td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        @php
                                            $tallied = $inc->talliedAmount();
                                        @endphp
                                        @if($tallied > 0)
                                            <a href="{{ route('income.show', $inc) }}" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100">
                                                ₹{{ number_format($tallied, 0) }} Tallied
                                            </a>
                                        @elseif($inc->tally_mode === 'separate')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">
                                                Standalone
                                            </span>
                                        @else
                                            <a href="{{ route('income.show', $inc) }}" class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200">
                                                + Tally Expenses
                                            </a>
                                        @endif
                                        @php $closeState = $closeStates[$inc->id] ?? null; @endphp
                                        @if($closeState && $closeState['state'] === 'closed')
                                            <span class="mt-1 block w-fit rounded-full px-2 py-0.5 text-[10px] font-bold {{ $closeState['outcome'] === 'kept' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}" title="Left ₹{{ number_format($closeState['left'], 2) }}">Closed · {{ $closeState['outcome'] === 'kept' ? 'Kept' : 'Unaccounted' }}{{ $closeState['is_auto'] ? ' (auto, '.$periodDays.' days)' : '' }}</span>
                                        @elseif($closeState && $closeState['state'] === 'open' && $closeState['days_left'] !== null && $closeState['days_left'] <= 7)
                                            <span class="mt-1 block w-fit rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700">Closes itself in {{ $closeState['days_left'] }} {{ Str::plural('day', $closeState['days_left']) }}</span>
                                        @endif
                                    </td>
                                    <td class="act-cell py-3 px-4 text-right whitespace-nowrap">
                                        @php
                                            $isClosed = $closeState && $closeState['state'] === 'closed';
                                            $incomeName = $inc->description ?: $inc->source;
                                            $reopenAsk = $inc->close_adjustment_amount === null ? null : [
                                                'title' => 'Reopen this income?', 'message' => 'The register adjustment it added will be removed.', 'field' => 'confirmed',
                                                'lines' => [['label' => '₹'.number_format((float) $inc->close_adjustment_amount, 2), 'detail' => 'added on '.$inc->close_adjustment_date?->format('d M Y')]],
                                                'choices' => [['value' => '1', 'label' => 'Reopen', 'detail' => $incomeName, 'tone' => 'neutral']],
                                            ];
                                            $deleteAsk = [
                                                'title' => 'Delete this income record?', 'message' => $incomeName.' · ₹'.number_format($inc->amount, 2).' · '.$inc->date->format('d M Y'), 'field' => 'confirmed',
                                                'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It is removed from your income.', 'tone' => 'danger']],
                                            ];
                                        @endphp
                                        <x-row-actions :title="$incomeName">
                                            @if($isClosed)
                                                <x-action-item :action="route('income.reopen', $inc)" :ask="$reopenAsk">Reopen</x-action-item>
                                            @elseif($closeState && $closeState['state'] === 'open')
                                                <x-action-item :href="route('income.show', $inc).'#close-out'">Close…</x-action-item>
                                            @endif
                                            @if($inc->tally_mode !== 'separate' || $tallied > 0)
                                                <x-action-item :href="route('income.show', $inc)">Tally</x-action-item>
                                            @endif
                                            <x-action-item :href="route('income.create', ['from' => $inc->id])" note="Opens the form filled in">Duplicate</x-action-item>
                                            <x-action-item :href="route('income.edit', $inc)">Edit</x-action-item>
                                            @isset($recurringLinks[$inc->id])
                                                <x-action-item :href="$recurringLinks[$inc->id]['url']" :note="$recurringLinks[$inc->id]['note']">{{ $recurringLinks[$inc->id]['label'] }}</x-action-item>
                                            @endisset
                                            <x-action-item :action="route('income.destroy', $inc)" method="DELETE" danger :ask="$deleteAsk">Delete</x-action-item>
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                    {{ $incomes->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
