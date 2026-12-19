<x-app-layout title="Limits">
    @php
        $money = fn (float $amount): string => '₹'.number_format(abs($amount), fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $link = fn (array $changes = []): string => route('limits.index', array_filter([
            'book' => $book === 'normal' ? null : $book, 'period' => $period === 'month' ? null : $period, 'category' => $categoryId ?: null, ...$changes,
        ]));
        $isSingle = old('repeats', 'one') === 'one';
        $isMonth = old('period', 'month') === 'month';
    @endphp
    <div class="space-y-5">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Limits</h1>
            <p class="text-sm text-slate-500">What you want to spend at most, and how it went.</p>
        </div>

        <nav class="scroll-tabs" aria-label="Limits">
            @foreach($books as $key => $label)
                <a href="{{ route('limits.index', $key === 'normal' ? [] : ['book' => $key]) }}" @class(['ct-tab', 'is-on' => $book === $key]) @if($book === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if($canEdit)
            <section class="rc-card" aria-labelledby="limit-set" id="set">
                <div class="rc-card-head"><h2 id="limit-set">Set a limit</h2></div>
                <form method="POST" action="{{ route('limits.store') }}" class="lim-form" data-limit-form>
                    @csrf
                    <input type="hidden" name="book" value="{{ $book }}">
                    <label><span>For</span>
                        <select name="category_id" class="mc-input" aria-label="For">
                            <option value="">All expenses</option>
                            <x-category-options :categories="$categories" :selected="old('category_id')" />
                        </select>
                    </label>
                    <label><span>Time</span>
                        <select name="period" data-native class="mc-input">
                            @foreach(['month' => 'Month', 'week' => 'Week', 'day' => 'Day'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('period', 'month') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label><span>Repeats</span>
                        <select name="repeats" data-native class="mc-input">
                            <option value="one" @selected($isSingle)>Only one {{ old('period', 'month') }}</option>
                            <option value="every" @selected(! $isSingle)>Every {{ old('period', 'month') }}</option>
                        </select>
                    </label>
                    <label data-when="month" @if(! $isSingle || ! $isMonth) hidden @endif><span>Which month</span>
                        <input type="month" name="month" required @disabled(! $isSingle || ! $isMonth) min="{{ today()->format('Y-m') }}" value="{{ old('month', today()->format('Y-m')) }}" class="mc-input">
                    </label>
                    <label data-when="date" @if(! $isSingle || $isMonth) hidden @endif><span data-date-label>{{ old('period') === 'week' ? 'Any day of that week' : 'Which day' }}</span>
                        <input type="date" name="date" required @disabled(! $isSingle || $isMonth) value="{{ old('date', today()->toDateString()) }}" class="mc-input">
                    </label>
                    <label><span>Limit (₹)</span>
                        <input type="number" name="amount" required min="1" max="9999999999" step="0.01" inputmode="decimal" value="{{ old('amount') }}" class="mc-input">
                    </label>
                    <button type="submit" class="mc-save">Save</button>
                </form>
            </section>
        @endif

        <section class="rc-card" aria-labelledby="limit-now">
            <div class="rc-card-head"><h2 id="limit-now">Now</h2></div>
            @if($now->isEmpty())
                <p class="p-5 text-sm text-slate-500">No limit counts now.</p>
            @else
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>For</th><th>Time</th><th class="rc-num">Limit</th><th class="rc-num">Spent</th><th class="rc-num">Left or over</th><th class="rc-w-act"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($now as $limit)
                                <tr>
                                    <td class="rc-name"><span>{{ $limit['category_id'] ? $limit['label'] : 'All expenses' }}</span></td>
                                    <td><span>{{ ucfirst($limit['when']) }}</span><small>{{ $limit['is_single'] ? 'Only this one' : 'Every '.$limit['period'] }}</small></td>
                                    <td class="rc-num">{{ $money($limit['limit']) }}</td>
                                    <td class="rc-num">{{ $money($limit['spent']) }}</td>
                                    <td class="rc-num"><b @class(['is-over' => $limit['left'] < 0])>{{ $money($limit['left']) }} {{ $limit['left'] < 0 ? 'over' : 'left' }}</b></td>
                                    <td class="rc-act">
                                        @if($canEdit)
                                            <x-row-actions label="More">
                                                <x-action-item :data-limit-fill="json_encode(['category_id' => $limit['category_id'] ?: '', 'period' => $limit['period'], 'repeats' => $limit['is_single'] ? 'one' : 'every', 'month' => substr($limit['from'], 0, 7), 'date' => $limit['from'], 'amount' => $limit['limit']])">Change</x-action-item>
                                                <x-action-item :action="route('limits.destroy', $limit['id'])" method="DELETE" danger>Remove</x-action-item>
                                            </x-row-actions>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if($coming->isNotEmpty())
            <section class="rc-card" aria-labelledby="limit-next">
                <div class="rc-card-head"><h2 id="limit-next">Next month and other chosen times</h2></div>
                <div class="rc-scroll">
                    <table class="rc">
                        <thead><tr><th>When</th><th>For</th><th class="rc-num">Limit</th><th class="rc-w-act2"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($coming as $row)
                                @php
                                    $limit = $row['limit'];
                                    $same = ['category_id' => $limit->category_id ?: '', 'period' => $limit->period, 'repeats' => 'one', 'month' => $row['start']->format('Y-m'), 'date' => $row['start']->toDateString()];
                                @endphp
                                <tr>
                                    <td class="rc-name"><span>{{ $row['name'] }}</span></td>
                                    <td>{{ $row['label'] }}</td>
                                    <td class="rc-num"><b>{{ $limit->amount === null ? 'No limit' : $money($limit->amount) }}</b>@if($limit->is_single && $row['usual'] !== null)<small>Usually {{ $money($row['usual']) }}</small>@endif</td>
                                    <td class="rc-act">
                                        @if($canEdit)
                                            <div class="rc-do">
                                                <button type="button" class="bulk-btn" data-limit-fill="{{ json_encode([...$same, 'amount' => $limit->amount ?? '']) }}">Change</button>
                                                @if($limit->is_single)
                                                    <form method="POST" action="{{ route('limits.destroy', $limit) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="bulk-btn">{{ $row['usual'] === null ? 'Remove' : 'Usual limit' }}</button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('limits.store') }}">
                                                        @csrf
                                                        <input type="hidden" name="book" value="{{ $book }}">
                                                        <input type="hidden" name="is_off" value="1">
                                                        @foreach(collect($same)->except('date') as $name => $value)
                                                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                                        @endforeach
                                                        <button type="submit" class="bulk-btn">No limit</button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="rc-card" aria-labelledby="limit-rules">
            <div class="rc-card-head"><h2 id="limit-rules">Rules</h2></div>
            <ul class="lim-rules">
                <li><b>Only one</b> counts for that month, week or day. Then your usual limit is back.</li>
                <li><b>Every</b> repeats until you change or remove it. A change counts from the running month, week or day. Earlier ones keep the limit they had.</li>
                <li><b>Next month:</b> press Change for another amount, or No limit to cancel it. The month after is as usual.</li>
                <li>Nothing is carried over. A week is Monday to Sunday. A main category counts its subcategories too.</li>
                <li>Limits only warn. You can always save an expense.</li>
            </ul>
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

    @if($canEdit)
        <script>
            (function () {
                const form = document.querySelector('[data-limit-form]');
                const field = (name) => form.elements[name];
                const paint = () => {
                    const period = field('period').value;
                    const isSingle = field('repeats').value === 'one';
                    [...field('repeats').options].forEach((option) => { option.textContent = `${option.value === 'one' ? 'Only one' : 'Every'} ${period}`; });
                    form.querySelectorAll('[data-when]').forEach((label) => {
                        const isShown = isSingle && (label.dataset.when === 'month') === (period === 'month');
                        label.hidden = !isShown;
                        label.querySelector('input').disabled = !isShown;
                    });
                    form.querySelector('[data-date-label]').textContent = period === 'week' ? 'Any day of that week' : 'Which day';
                };
                [field('period'), field('repeats')].forEach((select) => select.addEventListener('change', paint));
                // Change in a row fills the form above
                document.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-limit-fill]');
                    if (!button) { return; }
                    Object.entries(JSON.parse(button.dataset.limitFill)).forEach(([name, value]) => {
                        field(name).value = value;
                        field(name).dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    document.getElementById('set').scrollIntoView({ block: 'center' });
                    field('amount').focus({ preventScroll: true });
                    field('amount').select();
                });
                paint();
            })();
        </script>
    @endif
</x-app-layout>
