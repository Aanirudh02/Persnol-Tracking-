<x-app-layout title="Coming up">
    @php $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2); @endphp
    <div class="space-y-5" data-recurring>
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Coming up</h1>
            <p class="text-sm text-slate-500">Until {{ $until->format('d M Y') }}, worked out from your past entries. Nothing here is saved as an entry.</p>
        </div>

        @include('finance.recurring._tabs', ['active' => 'coming-up'])

        <div class="grid grid-cols-2 gap-3">
            <div class="rc-stat"><p>To pay, about</p><b class="text-rose-700">{{ $money($to_pay) }}</b></div>
            <div class="rc-stat"><p>To receive, about</p><b class="text-emerald-700">{{ $money($to_receive) }}</b></div>
        </div>

        <section class="rc-card" aria-label="Coming up">
            @if($rows->isEmpty())
                <p class="p-8 text-center text-sm text-slate-500">Nothing is due in the next month. Items you track on the recurring pages show here by date.</p>
            @else
                <table class="rc">
                    <thead><tr><th class="rc-w-next">Date</th><th>Name</th><th class="rc-w-l">Kind</th><th class="rc-num rc-w-m">Amount</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td data-l="Date"><x-recurring.due :date="$row['date']" /></td>
                                <td class="rc-name"><a href="{{ $row['url'] }}">{{ $row['name'] }}</a></td>
                                <td data-l="Kind"><span>{{ $row['kind'] }}</span></td>
                                <td class="rc-num" data-l="Amount">
                                    @if($row['amount'] === null)
                                        <span class="text-slate-500">Not known yet</span>
                                    @else
                                        <b class="{{ $row['incoming'] ? 'text-emerald-700' : '' }}">{{ $row['about'] ? 'about ' : '' }}{{ $money($row['amount']) }}</b>
                                    @endif
                                </td>
                                <td class="rc-act"><a href="{{ $row['add_url'] }}" class="ra-btn" aria-label="{{ $row['add_label'] }}: {{ $row['name'] }}">{{ $row['add_label'] }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="space-y-1 text-sm text-slate-500">
            @if($unknown->isNotEmpty())
                <p>Not enough entries yet: @foreach($unknown as $mark)<a href="{{ route('recurring.show', $mark) }}" class="font-semibold text-slate-700 underline">{{ $mark->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
            @endif
            @if($quiet->isNotEmpty())
                <p>May have stopped, so not counted here: @foreach($quiet as $mark)<a href="{{ route('recurring.index', $mark->book) }}" class="font-semibold text-slate-700 underline">{{ $mark->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
            @endif
            <p>Daily and no-fixed-time items are not listed here.</p>
        </div>
    </div>
</x-app-layout>
