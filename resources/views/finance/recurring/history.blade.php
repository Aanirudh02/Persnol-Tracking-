<x-app-layout :title="$item['name'].' history'">
    @php
        $incoming = $book === 'income';
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $showRoute = ['normal' => 'expenses.show', 'personal' => 'personal-expenses.show', 'income' => 'income.show'][$book];
        $entries = $item['entries'];
        $isCategory = $item['category_id'] !== null;
        $gap = $item['guess']['gap'];
        $about = array_filter([
            'Found by the app',
            $entries->count().' times, '.match (true) { $gap === 0 => 'at no fixed time', $gap === 1 => 'about every day', default => 'about every '.$gap.' days' },
            $money(round((float) $entries->sum('amount'), 2)).' in all',
        ]);
        $usual = $categoryLabels[$usualCategory] ?? null;
        $inUsual = $entries->where('category_id', $usualCategory)->count();
        $isBroad = $usual && in_array(mb_strtolower(trim(Str::afterLast($usual, ' → '))), config('recurring.broad_categories'), true);
    @endphp
    <div class="space-y-5" data-recurring>
        <x-form-header :back="route('recurring.index', $book)" :back-label="$title" :title="$item['name']" :subtitle="implode(' · ', $about)" />

        <section class="rc-card" aria-label="Track this">
            <div class="rc-ask">
                <div><b>Not tracked yet</b><span>Change the timing if it is wrong, then track.</span></div>
                @include('finance.recurring._found_form')
            </div>
        </section>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @if($isCounted)
                <div class="rc-stat"><p>This month</p><b>{{ $money($thisMonth['total']) }}</b></div>
                <div class="rc-stat"><p>Times this month</p><b>{{ $thisMonth['times'] }}</b></div>
                <div class="rc-stat"><p>Each time, average</p><b>{{ $money($average) }}</b></div>
            @else
                <div class="rc-stat"><p>Latest</p><b>{{ $money($item['last']['amount']) }}</b></div>
                <div class="rc-stat"><p>Average</p><b>{{ $money($average) }}</b></div>
                <div class="rc-stat"><p>Since {{ $entries->first()['date']->format('d M Y') }}</p><b><x-recurring.change :now="$item['last']['amount']" :before="$entries->first()['amount']" :incoming="$incoming" /></b></div>
            @endif
        </div>

        @include('finance.recurring._graph')

        @unless($incoming)
            <section class="rc-card" aria-labelledby="rc-category">
                <div class="rc-card-head"><h2 id="rc-category">Category check</h2></div>
                <div class="rc-ask">
                    <div>
                        @if($usual === null)
                            <b>These entries have no category</b>
                        @elseif($inUsual === $entries->count())
                            <b>All {{ $entries->count() }} are in {{ $usual }}</b>
                        @else
                            <b>{{ $inUsual }} of {{ $entries->count() }} are in {{ $usual }}</b>
                            <span>The others: {{ $entries->where('category_id', '!=', $usualCategory)->map(fn (array $entry): string => $categoryLabels[$entry['category_id']] ?? 'No category')->unique()->implode(', ') }}. Open an entry below to correct it.</span>
                        @endif
                        @if($usual !== null)
                            @if($others->isEmpty())
                                <span>Nothing else untracked is in this category.</span>
                            @else
                                <span>{{ $others->count() }} more in this category {{ $others->count() === 1 ? 'is' : 'are' }} not part of it: {{ $others->pluck('description')->filter()->unique()->take(4)->implode(', ') ?: 'no description' }}{{ $others->pluck('description')->filter()->unique()->count() > 4 ? ' and others' : '' }}</span>
                            @endif
                        @endif
                    </div>
                    @if($others->isNotEmpty() && ! $isCategory && ! $isBroad)
                        <div class="rc-ask-do"><a href="{{ route('recurring.create', ['book' => $book, 'category' => $usualCategory]) }}" class="bulk-btn">Track the whole category</a></div>
                    @endif
                </div>
            </section>
        @endunless

        <section class="rc-card" aria-label="Entries">
            @include('finance.recurring._sort')
            <div class="rc-scroll">
                <table class="rc rc-entries">
                    <thead>
                        <tr>
                            <th class="rc-w-date">Date</th><th>Description</th>
                            <th class="rc-num rc-w-m">Amount</th><th class="rc-num rc-w-m">Change</th><th class="rc-w-l">Days since the one before</th>
                            @unless($incoming)<th>Category</th>@endunless
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $line)
                            @php
                                $entry = $line['entry'];
                                $days = $line['before'] ? (int) $line['before']['date']->copy()->startOfDay()->diffInDays($entry['date']->copy()->startOfDay()) : null;
                            @endphp
                            <tr>
                                <td data-l="Date"><span class="whitespace-nowrap">{{ $entry['date']->format('d M Y') }}</span></td>
                                <td class="rc-name"><a href="{{ route($showRoute, $entry['id']) }}">{{ $entry['description'] ?: 'No description' }}</a></td>
                                <td class="rc-num" data-l="Amount"><b>{{ $money($entry['amount']) }}</b></td>
                                <td class="rc-num" data-l="Change">
                                    @if($line['before'] === null)
                                        <span class="text-slate-500">First</span>
                                    @else
                                        <x-recurring.change :now="$entry['amount']" :before="$line['before']['amount']" :incoming="$incoming" />
                                    @endif
                                </td>
                                <td data-l="Since the one before"><span>{{ match (true) { $days === null => 'First', $days === 0 => 'Same day', default => $days.' '.Str::plural('day', $days) } }}</span></td>
                                @unless($incoming)<td data-l="Category"><x-category-badge :category="$categories[$entry['category_id']] ?? null" /></td>@endunless
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())
                <div class="border-t border-slate-100 p-4">{{ $rows->links() }}</div>
            @endif
        </section>

        @include('finance.recurring._dialogs')
    </div>
</x-app-layout>
