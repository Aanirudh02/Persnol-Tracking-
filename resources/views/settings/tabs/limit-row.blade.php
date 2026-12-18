{{-- One limit in My choices: $name of the list, $index and $row (amount, with period, or category_id when $categories is given) --}}
<div class="mc-row" data-limit-row>
    <div class="mc-what">
        @isset($categories)
            <select name="{{ $name }}[{{ $index }}][category_id]" required class="mc-input" aria-label="Category">
                <option value="">Choose a category</option>
                <x-category-options :categories="$categories" :selected="$row['category_id'] ?? null" />
            </select>
        @else
            <select name="{{ $name }}[{{ $index }}][period]" required data-limit-period class="mc-input" aria-label="Month, week or day">
                @foreach(App\Services\SpendingLimitService::PERIOD_NAMES as $period => $label)
                    <option value="{{ $period }}" @selected(($row['period'] ?? null) === $period)>{{ $label }}</option>
                @endforeach
            </select>
        @endisset
    </div>
    <div class="mc-amount">
        <input type="number" name="{{ $name }}[{{ $index }}][amount]" required min="1" max="9999999999" step="0.01" inputmode="decimal" value="{{ $row['amount'] ?? '' }}" placeholder="{{ isset($categories) ? '₹ a month' : '₹' }}" aria-label="Limit" class="mc-input">
    </div>
    <button type="button" data-limit-remove class="mc-remove" aria-label="Remove this limit">&times;</button>
</div>
