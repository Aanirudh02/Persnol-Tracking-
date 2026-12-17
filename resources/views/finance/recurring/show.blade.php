<x-app-layout :title="$mark->name">
    @php
        $incoming = $mark->book === 'income';
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $editRoute = ['normal' => 'expenses.edit', 'personal' => 'personal-expenses.edit', 'income' => 'income.edit'][$mark->book];
        $last = $row['last'];
        $isItem = $mark->match === App\Models\RecurringMark::ITEM;
        $stoppedText = 'Stopped on '.$mark->stopped_on?->format('d M Y').($mark->stop_reason ? ' ('.$mark->stop_reason.')' : '').' · was '.lcfirst($mark->timing()->label());
        $about = array_filter([
            $mark->isStopped() ? $stoppedText : $mark->timing()->label(),
            $mark->isPaused() ? 'paused'.($mark->paused_until ? ' until '.$mark->paused_until->format('d M Y') : '') : null,
            $isItem ? $row['category'] : 'everything in '.($row['category'] ?? $mark->name),
            $row['next'] ? 'next '.$row['next']->format('d M Y') : null,
        ]);
    @endphp
    <div class="space-y-5" data-recurring>
        <x-form-header :back="route('recurring.index', $mark->book)" :back-label="$title" :title="$mark->name" :subtitle="implode(' · ', $about)">
            <div class="flex items-center gap-2">
                @unless($mark->isStopped())
                    <a href="{{ App\Services\ComingUpService::addUrl($mark) }}" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add again</a>
                @endunless
                @include('finance.recurring._actions', ['hideOpen' => true])
            </div>
        </x-form-header>

        @if($rows->total() === 0)
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500 shadow-sm">No entries yet. An entry {{ $isItem ? 'with the description “'.$mark->name.'”' : 'in this category' }} joins by itself.</div>
        @else
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @if($isCounted)
                    <div class="rc-stat"><p>This month</p><b>{{ $money($row['month_total']) }}</b></div>
                    <div class="rc-stat"><p>Times this month</p><b>{{ $row['month_times'] }}</b></div>
                    <div class="rc-stat"><p>Each time, average</p><b>{{ $money($average) }}</b></div>
                @else
                    <div class="rc-stat"><p>Latest</p><b>{{ $money($last['amount']) }}</b></div>
                    <div class="rc-stat"><p>Average</p><b>{{ $money($average) }}</b></div>
                    <div class="rc-stat"><p>Since {{ $first['date']->format('d M Y') }}</p><b><x-recurring.change :now="$last['amount']" :before="$first['amount']" :incoming="$incoming" /></b></div>
                @endif
            </div>

            @if($points->count() > 1)
                <section class="rc-card p-4 sm:p-5">
                    <h2 class="mb-3 text-sm font-bold text-slate-900">{{ $isCounted ? 'Total each month' : 'Amount each time' }}</h2>
                    <div class="h-56"><canvas data-rec-chart="{{ $points->toJson() }}" role="img" aria-label="{{ $points->map(fn (array $point): string => $point['label'].' '.$money($point['amount']))->join(', ') }}"></canvas></div>
                </section>
            @endif

            <section class="rc-card" aria-label="Entries">
                <table class="rc">
                    <thead>
                        <tr>
                            <th class="rc-w-date">Date</th><th>Description</th><th class="rc-num rc-w-m">Amount</th>
                            @unless($isCounted)
                                <th class="rc-num rc-w-m">Change</th>
                                @unless($incoming)<th>Reason</th>@endunless
                            @endunless
                            <th class="rc-w-act"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $line)
                            @php
                                $entry = $line['entry'];
                                $entryTitle = $entry['date']->format('d M Y').' · '.$money($entry['amount']);
                            @endphp
                            <tr>
                                <td data-l="Date"><span class="whitespace-nowrap">{{ $entry['date']->format('d M Y') }}</span></td>
                                <td class="rc-name"><span>{{ $entry['description'] ?: 'No description' }}</span></td>
                                <td class="rc-num" data-l="Amount"><b>{{ $money($entry['amount']) }}</b></td>
                                @unless($isCounted)
                                    <td class="rc-num" data-l="Change">
                                        @if($line['before'] === null)
                                            <span class="text-slate-500">First</span>
                                        @else
                                            <x-recurring.change :now="$entry['amount']" :before="$line['before']" :incoming="$incoming" />
                                        @endif
                                    </td>
                                    @unless($incoming)
                                        <td data-l="Reason" class="[overflow-wrap:anywhere]"><span>{{ $entry['note'] ?: '–' }}</span></td>
                                    @endunless
                                @endunless
                                <td class="rc-act">
                                    <x-row-actions :title="$entryTitle">
                                        <x-action-item :href="route($editRoute, $entry['id'])">Edit entry</x-action-item>
                                        @if(! $isCounted && ! $incoming)
                                            <x-action-item data-rec-open="reason" :data-action="route('recurring.entries.reason', [$mark, $entry['id']])" :data-name="$entryTitle" :data-values="json_encode(['amount_change_note' => $entry['note'] ?? ''])">{{ $entry['note'] ? 'Edit reason' : 'Add reason' }}</x-action-item>
                                        @endif
                                        @if($line['can_take_out'])
                                            <x-action-item :action="route('recurring.entries.take-out', [$mark, $entry['id']])" method="DELETE" note="It is something else">Take out of this item</x-action-item>
                                        @endif
                                    </x-row-actions>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if($rows->hasPages())
                    <div class="border-t border-slate-100 p-4">{{ $rows->links() }}</div>
                @endif
            </section>
        @endif

        @include('finance.recurring._dialogs')
    </div>
</x-app-layout>
