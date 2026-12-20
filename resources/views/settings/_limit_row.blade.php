{{-- One limit in Settings → My choices: $book, $index, $row (its values), $categories. See resources/js/limits.js --}}
@php
    $name = fn (string $field): string => "limits[{$book}][{$index}][{$field}]";
    $period = $row['period'] ?? 'month';
    $isSingle = ($row['repeats'] ?? 'every') === 'one';
@endphp
<div class="lim" data-limit-row @if($isNew ?? false) data-limit-new @endif>
    <label><span>For</span>
        <select name="{{ $name('category_id') }}" data-native data-l="category" class="mc-input">
            <option value="">All expenses</option>
            <x-category-options :categories="$categories" :selected="$row['category_id'] ?? null" />
        </select>
    </label>
    <label><span>Time</span>
        <select name="{{ $name('period') }}" data-native data-l="period" class="mc-input">
            @foreach(['month' => 'Month', 'week' => 'Week', 'day' => 'Day'] as $value => $label)
                <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label><span>Repeats</span>
        <select name="{{ $name('repeats') }}" data-native data-l="repeats" class="mc-input">
            <option value="every" @selected(! $isSingle)>Every {{ $period }}</option>
            <option value="one" @selected($isSingle)>Only one {{ $period }}</option>
        </select>
    </label>
    <label @if(! $isSingle || $period !== 'month') hidden @endif><span>Which month</span>
        <input type="month" name="{{ $name('month') }}" data-l="month" required @disabled(! $isSingle || $period !== 'month') value="{{ $row['month'] ?? today()->format('Y-m') }}" class="mc-input">
    </label>
    <label @if(! $isSingle || $period === 'month') hidden @endif><span data-l="day-label">Which day</span>
        <input type="date" name="{{ $name('date') }}" data-l="date" required @disabled(! $isSingle || $period === 'month') value="{{ $row['date'] ?? today()->toDateString() }}" class="mc-input">
    </label>
    <label><span>Limit (₹)</span>
        <input type="number" name="{{ $name('amount') }}" data-l="amount" @required(! $isSingle && ! ($isNew ?? false)) min="1" max="9999999999" step="0.01" inputmode="decimal" value="{{ $row['amount'] ?? '' }}" class="mc-input">
    </label>
    <button type="button" class="bulk-btn is-danger" data-limit-remove>Remove</button>
</div>
