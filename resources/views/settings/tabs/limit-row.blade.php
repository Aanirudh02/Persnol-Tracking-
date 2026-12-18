{{-- One limit in My choices: $name of the list, $index and $row (amount, with period, or category_id when $categories is given) --}}
<div class="flex flex-wrap items-start gap-2 sm:flex-nowrap" data-limit-row>
    <div class="w-full min-w-0 sm:w-auto sm:flex-1">
        @isset($categories)
            <select name="{{ $name }}[{{ $index }}][category_id]" required class="min-h-11 w-full rounded-xl border border-slate-300 px-3 py-2" aria-label="Category">
                <option value="">Choose a category</option>
                <x-category-options :categories="$categories" :selected="$row['category_id'] ?? null" />
            </select>
        @else
            <select name="{{ $name }}[{{ $index }}][period]" required data-limit-period class="min-h-11 w-full rounded-xl border border-slate-300 px-3 py-2" aria-label="Month, week or day">
                @foreach(App\Services\SpendingLimitService::PERIOD_NAMES as $period => $label)
                    <option value="{{ $period }}" @selected(($row['period'] ?? null) === $period)>{{ $label }}</option>
                @endforeach
            </select>
        @endisset
    </div>
    <div class="min-w-0 flex-1 sm:w-40 sm:flex-none">
        <input type="number" name="{{ $name }}[{{ $index }}][amount]" required min="1" max="9999999999" step="0.01" inputmode="decimal" value="{{ $row['amount'] ?? '' }}" placeholder="{{ isset($categories) ? '₹ a month' : '₹' }}" aria-label="Limit" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 py-2">
    </div>
    <button type="button" data-limit-remove class="h-11 w-11 shrink-0 rounded-xl border border-slate-300 text-lg text-slate-500 hover:bg-slate-50" aria-label="Remove this limit">&times;</button>
</div>
