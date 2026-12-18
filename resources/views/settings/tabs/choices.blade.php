<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-lg font-semibold text-slate-900 dark:text-white">My choices</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Only for you. Other people who log in have their own.</p>
    </div>
    <form action="{{ route('settings.choices') }}" method="POST" class="p-6 space-y-4 text-sm">
        @csrf
        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-semibold text-slate-800">My part of a personal expense</legend>
            <p class="text-xs text-slate-500">What happens with the money you paid yourself when you save a personal expense.</p>
            @foreach(App\Models\UserSetting::MY_PART_CHOICES as $value => $label)
                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 hover:bg-slate-50">
                    <input type="radio" name="my_part" value="{{ $value }}" @checked($myPart === $value) class="h-4 w-4 accent-slate-900">
                    <span class="font-medium text-slate-800">{{ $label }}</span>
                </label>
            @endforeach
        </fieldset>
        <input type="hidden" name="has_limits" value="1">
        <input type="hidden" name="has_category_limits" value="1">
        @foreach(['normal', 'personal'] as $book)
            @php
                $selectable = $categoryLimits[$book]['categories'];
                $periodRows = old('has_limits')
                    ? array_values((array) old("limits.{$book}", []))
                    : collect($myLimits[$book])->map(fn ($amount, $period): array => ['period' => $period, 'amount' => $amount])->values()->all();
                $limitRows = old('has_category_limits')
                    ? array_values((array) old("category_limits.{$book}", []))
                    : $selectable->whereIn('id', array_keys($categoryLimits[$book]['limits']))->map(fn ($category): array => ['category_id' => $category->id, 'amount' => $categoryLimits[$book]['limits'][$category->id]])->values()->all();
            @endphp
            <fieldset class="space-y-2 pt-2" data-limit-box="limits-{{ $book }}" data-next="{{ count($periodRows) }}" data-max="{{ count(App\Services\SpendingLimitService::PERIODS) }}">
                <legend class="mb-1 text-sm font-semibold text-slate-800">My limits for {{ $book }} expenses</legend>
                <p class="text-xs text-slate-500">For a month, a week or a day: one, two or all three. You see what is left when you add {{ $book === 'normal' ? 'an expense' : 'a personal expense' }} and in the Finance Hub. Going over is only a warning.</p>
                <div class="space-y-2" data-limit-rows>
                    @foreach($periodRows as $index => $row)
                        @include('settings.tabs.limit-row', ['name' => "limits[{$book}]"])
                    @endforeach
                </div>
                <template data-limit-template>
                    @include('settings.tabs.limit-row', ['name' => "limits[{$book}]", 'index' => '__i__', 'row' => []])
                </template>
                <button type="button" data-limit-add class="min-h-11 rounded-xl border border-slate-300 px-4 text-xs font-bold text-slate-700 hover:bg-slate-50">+ Add a limit</button>
            </fieldset>
            <fieldset class="space-y-2 pt-2" data-limit-box="categories-{{ $book }}" data-next="{{ count($limitRows) }}">
                <legend class="mb-1 text-sm font-semibold text-slate-800">My category limits for {{ $book }} expenses</legend>
                <p class="text-xs text-slate-500">For a month. A main category counts its subcategories too.</p>
                <div class="space-y-2" data-limit-rows>
                    @foreach($limitRows as $index => $row)
                        @include('settings.tabs.limit-row', ['name' => "category_limits[{$book}]", 'categories' => $selectable])
                    @endforeach
                </div>
                <template data-limit-template>
                    @include('settings.tabs.limit-row', ['name' => "category_limits[{$book}]", 'categories' => $selectable, 'index' => '__i__', 'row' => []])
                </template>
                <button type="button" data-limit-add class="min-h-11 rounded-xl border border-slate-300 px-4 text-xs font-bold text-slate-700 hover:bg-slate-50">+ Add a category limit</button>
            </fieldset>
        @endforeach
        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">Save</button>
    </form>
</div>
<script>
    document.querySelectorAll('[data-limit-box]').forEach((box) => {
        const rows = box.querySelector('[data-limit-rows]');
        const add = box.querySelector('[data-limit-add]');
        const paint = () => { add.hidden = rows.children.length >= Number(box.dataset.max || Infinity); };
        add.addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', box.querySelector('[data-limit-template]').innerHTML.replaceAll('__i__', box.dataset.next++));
            const row = rows.lastElementChild;
            // A new month / week / day row starts with the first one not used yet
            const period = row.querySelector('[data-limit-period]');
            if (period) {
                const used = [...rows.querySelectorAll('[data-limit-period]')].filter((select) => select !== period).map((select) => select.value);
                period.value = [...period.options].find((option) => !used.includes(option.value))?.value;
            }
            paint();
            row.scrollIntoView({ block: 'nearest' });
        });
        rows.addEventListener('click', (event) => {
            event.target.closest('[data-limit-remove]')?.closest('[data-limit-row]').remove();
            paint();
        });
        paint();
    });
</script>
