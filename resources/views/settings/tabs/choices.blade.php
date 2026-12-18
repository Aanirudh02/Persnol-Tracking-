@php
    $books = ['normal' => 'Normal expenses', 'personal' => 'Personal expenses'];
    $hasError = fn (string $book): bool => collect($errors->keys())->contains(fn (string $key): bool => str_starts_with($key, "limits.{$book}") || str_starts_with($key, "category_limits.{$book}"));
    $errorBook = collect(array_keys($books))->first($hasError);
@endphp
<div class="mc-card">
    <header class="mc-head">
        <h2>My choices</h2>
        <p>Only for you. Other people who log in have their own.</p>
    </header>
    <form action="{{ route('settings.choices') }}" method="POST" data-choices data-error-book="{{ $errorBook }}">
        @csrf
        <section class="mc-part">
            <div class="mc-text">
                <label for="my-part">My part of a personal expense</label>
                <p>What the money you paid yourself becomes when you save a personal expense: an adjustment, a normal expense too, or neither.</p>
            </div>
            <div class="mc-control">
                <select id="my-part" name="my_part" required class="mc-input">
                    @foreach(App\Models\UserSetting::MY_PART_CHOICES as $value => $label)
                        <option value="{{ $value }}" @selected(old('my_part', $myPart) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        <section class="mc-limits" aria-labelledby="my-limits">
            <div class="mc-limits-head">
                <div class="mc-text">
                    <h3 id="my-limits">My limits</h3>
                    <p>You see what is left when you add an expense and in the Finance Hub. Going over is only a warning.</p>
                </div>
                <div class="mc-tabs" role="tablist" aria-label="Limits for">
                    @foreach($books as $book => $label)
                        <button type="button" role="tab" id="limit-tab-{{ $book }}" aria-controls="limit-panel-{{ $book }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-limit-tab="{{ $book }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <input type="hidden" name="has_limits" value="1">
            <input type="hidden" name="has_category_limits" value="1">
            @foreach($books as $book => $label)
                @php
                    $selectable = $categoryLimits[$book]['categories'];
                    $periodRows = old('has_limits')
                        ? array_values((array) old("limits.{$book}", []))
                        : collect($myLimits[$book])->map(fn ($amount, $period): array => ['period' => $period, 'amount' => $amount])->values()->all();
                    $limitRows = old('has_category_limits')
                        ? array_values((array) old("category_limits.{$book}", []))
                        : $selectable->whereIn('id', array_keys($categoryLimits[$book]['limits']))->map(fn ($category): array => ['category_id' => $category->id, 'amount' => $categoryLimits[$book]['limits'][$category->id]])->values()->all();
                @endphp
                <div class="mc-panel" role="tabpanel" id="limit-panel-{{ $book }}" aria-labelledby="limit-tab-{{ $book }}" data-limit-panel="{{ $book }}" @if(! $loop->first) hidden @endif>
                    <fieldset class="mc-box" data-limit-box="limits-{{ $book }}" data-next="{{ count($periodRows) }}" data-max="{{ count(App\Services\SpendingLimitService::PERIODS) }}">
                        <legend>In all</legend>
                        <p>For a month, a week or a day: one, two or all three.</p>
                        <div class="mc-rows" data-limit-rows>
                            @foreach($periodRows as $index => $row)
                                @include('settings.tabs.limit-row', ['name' => "limits[{$book}]"])
                            @endforeach
                        </div>
                        <template data-limit-template>
                            @include('settings.tabs.limit-row', ['name' => "limits[{$book}]", 'index' => '__i__', 'row' => []])
                        </template>
                        <button type="button" data-limit-add class="mc-add">+ Add a limit</button>
                    </fieldset>
                    <fieldset class="mc-box" data-limit-box="categories-{{ $book }}" data-next="{{ count($limitRows) }}">
                        <legend>By category</legend>
                        <p>For a month. A main category counts its subcategories too.</p>
                        <div class="mc-rows" data-limit-rows>
                            @foreach($limitRows as $index => $row)
                                @include('settings.tabs.limit-row', ['name' => "category_limits[{$book}]", 'categories' => $selectable])
                            @endforeach
                        </div>
                        <template data-limit-template>
                            @include('settings.tabs.limit-row', ['name' => "category_limits[{$book}]", 'categories' => $selectable, 'index' => '__i__', 'row' => []])
                        </template>
                        <button type="button" data-limit-add class="mc-add">+ Add a category limit</button>
                    </fieldset>
                </div>
            @endforeach
        </section>

        <footer class="mc-foot"><button type="submit" class="mc-save">Save</button></footer>
    </form>
</div>
<script>
    (function () {
        const form = document.querySelector('[data-choices]');
        const tabs = [...form.querySelectorAll('[data-limit-tab]')];
        const panels = [...form.querySelectorAll('[data-limit-panel]')];
        const KEY = 'settings:limit-tab';
        const open = (book) => {
            tabs.forEach((tab) => {
                const isOn = tab.dataset.limitTab === book;
                tab.setAttribute('aria-selected', String(isOn));
                tab.tabIndex = isOn ? 0 : -1;
            });
            panels.forEach((panel) => { panel.hidden = panel.dataset.limitPanel !== book; });
            try { sessionStorage.setItem(KEY, book); } catch { /* private mode */ }
        };
        let last = null;
        try { last = sessionStorage.getItem(KEY); } catch { /* private mode */ }
        open(form.dataset.errorBook || (tabs.some((tab) => tab.dataset.limitTab === last) ? last : 'normal'));
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => open(tab.dataset.limitTab));
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) { return; }
                event.preventDefault();
                const next = tabs[(index + 1) % tabs.length];
                open(next.dataset.limitTab);
                next.focus();
            });
        });
        // The shared form check skips hidden fields: open the tab with the unfinished row first (window runs before it)
        window.addEventListener('submit', (event) => {
            if (event.target !== form) { return; }
            const wrong = panels.filter((panel) => panel.querySelector('select:invalid, input:invalid'));
            if (wrong.length && wrong.every((panel) => panel.hidden)) { open(wrong[0].dataset.limitPanel); }
        }, true);

        form.querySelectorAll('[data-limit-box]').forEach((box) => {
            const rows = box.querySelector('[data-limit-rows]');
            const add = box.querySelector('[data-limit-add]');
            const paint = () => { add.hidden = rows.querySelectorAll('[data-limit-row]').length >= Number(box.dataset.max || Infinity); };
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
    })();
</script>
