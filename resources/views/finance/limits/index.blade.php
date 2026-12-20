<x-app-layout title="Limits">
    @php
        $money = fn (float $amount): string => '₹'.number_format(abs($amount), fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $link = fn (array $changes = []): string => route('limits.index', array_filter([
            'book' => $book === 'normal' ? null : $book, 'period' => $period === 'month' ? null : $period, 'category' => $categoryId ?: null, ...$changes,
        ]));
    @endphp
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Limits</h1>
                <p class="text-sm text-slate-500">What is left now, and how earlier times went.</p>
            </div>
            @if($canSet)<a href="{{ route('settings.index') }}#choices" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-slate-700 sm:w-auto">Set limits</a>@endif
        </div>

        <nav class="scroll-tabs" aria-label="Limits">
            @foreach($books as $key => $label)
                <a href="{{ route('limits.index', $key === 'normal' ? [] : ['book' => $key]) }}" @class(['ct-tab', 'is-on' => $book === $key]) @if($book === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <section class="rc-card" aria-labelledby="limit-now">
            <div class="rc-card-head"><h2 id="limit-now">Left now</h2></div>
            @if($now->isEmpty())
                <p class="p-5 text-sm text-slate-500">No limit counts now.</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>For</th><th>Time</th><th class="rc-num">Limit</th><th class="rc-num">Spent</th><th class="rc-num">Left or over</th></tr></thead>
                        <tbody>
                            @foreach($now as $limit)
                                <tr>
                                    <td class="rc-name" data-under="{{ $money($limit['left']) }} {{ $limit['left'] < 0 ? 'over' : 'left' }}"><span>{{ $limit['category_id'] ? $limit['label'] : 'All expenses' }}</span></td>
                                    <td><span>{{ ucfirst($limit['when']) }}</span><small>{{ $limit['is_single'] ? 'Only this one' : 'Every '.$limit['period'] }}</small></td>
                                    <td class="rc-num">{{ $money($limit['limit']) }}</td>
                                    <td class="rc-num">{{ $money($limit['spent']) }}</td>
                                    <td class="rc-num"><b @class(['is-over' => $limit['left'] < 0])>{{ $money($limit['left']) }} {{ $limit['left'] < 0 ? 'over' : 'left' }}</b></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="rc-card" aria-labelledby="limit-history" id="history">
            <div class="rc-card-head justify-between">
                <h2 id="limit-history">History</h2>
                <form method="GET" action="{{ route('limits.index') }}#history" data-no-fe>
                    @if($book !== 'normal')<input type="hidden" name="book" value="{{ $book }}">@endif
                    @if($period !== 'month')<input type="hidden" name="period" value="{{ $period }}">@endif
                    <select name="category" class="mc-input" aria-label="History of" onchange="this.form.submit()">
                        <option value="">All expenses</option>
                        <x-category-options :categories="$categories" :selected="$categoryId ?: null" />
                    </select>
                </form>
            </div>
            <div class="rc-sort">
                @foreach(['month' => 'Months', 'week' => 'Weeks', 'day' => 'Days'] as $key => $label)
                    <a href="{{ $link(['period' => $key === 'month' ? null : $key]) }}#history" @class(['is-on' => $period === $key]) @if($period === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <div class="rc-scroll">
                <table class="rc">
                    <thead><tr><th>Date</th><th class="rc-num">Limit</th><th class="rc-num">Spent</th><th class="rc-num">Left or over</th></tr></thead>
                    <tbody>
                        @foreach($history as $row)
                            <tr>
                                <td class="rc-name"><span>{{ $row['name'] }}</span>@if($row['isNow'])<small>So far</small>@endif</td>
                                <td class="rc-num">{{ $row['limit'] === null ? 'No limit' : $money($row['limit']) }}</td>
                                <td class="rc-num">{{ $money($row['spent']) }}</td>
                                <td class="rc-num">@if($row['left'] === null)—@else<b @class(['is-over' => $row['left'] < 0])>{{ $money($row['left']) }} {{ $row['left'] < 0 ? 'over' : 'left' }}</b>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
