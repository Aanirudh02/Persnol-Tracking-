{{-- Keyboard-first Add Food / Snack form, in the same style as the expense and income forms (.xf).
     resources/js/food-form.js drives it: Enter moves to the next field and never saves; Ctrl+Enter saves,
     Ctrl+Shift+Enter saves & adds another. Item rows (Alt+N adds one), Include GST (Alt+X), Snack / tea (Alt+S),
     tracking and payment method are chips (1–9, ← →), More (Alt+O) holds the notes. Hidden inputs keep
     is_snack, expense_mode and payment_method up to date. --}}
@php
    $methods = collect($paymentMethods)->reject(fn ($item) => strcasecmp($item, 'split') === 0)->values();
    $hasOld = session()->hasOldInput();
    $old = fn (string $key, mixed $default = null): mixed => $hasOld ? old($key, $default) : $default;
    $values = [
        'items' => array_values(array_filter((array) $old('items', []), 'is_array')),
        'gst_amount' => $old('gst_amount'),
        'is_snack' => $hasOld ? (bool) old('is_snack') : request()->boolean('is_snack'),
        'book' => $old('book', request('for', request('book'))) === 'personal' ? 'personal' : 'normal',
        'expense_mode' => $old('expense_mode', 'none'),
        'parent_expense_id' => $old('parent_expense_id'),
        'payment_method' => $old('payment_method'),
        'date' => $old('date', now()->toDateString()),
        'time' => $old('time'),
        'location' => $old('location'),
        'notes' => $old('notes'),
        'my_part' => $old('my_part', $myPartDefault),
    ];
    $config = [
        'categories' => $categories->map(fn ($category) => ['id' => $category->id, 'name' => $category->name])->values(),
        'methods' => $methods,
        'books' => [
            ['key' => 'normal', 'label' => 'Normal'],
            ['key' => 'personal', 'label' => 'Personal'],
        ],
        'parts' => [
            ['key' => 'adjustment', 'label' => 'Adjustment', 'hint' => 'It leaves your cash or account, but is not counted as your normal expense.'],
            ['key' => 'expense', 'label' => 'Also a normal expense', 'hint' => 'It is also filed in your normal expenses.'],
            ['key' => 'none', 'label' => 'Only save it', 'hint' => 'Only the personal expense. Your cash and accounts do not change.'],
        ],
        'modes' => [
            ['key' => 'none', 'label' => 'Habit only', 'hint' => 'Only the food log. No expense is added.'],
            ['key' => 'separate', 'label' => 'New expense', 'hint' => 'Adds one expense for the total, in your Food or Snacks category.', 'personal_hint' => 'Adds one personal expense for the total, in your personal Food or Snacks category.'],
            ['key' => 'sub_item', 'label' => 'Under an expense', 'hint' => 'Items go under an expense or group you already recorded (e.g. Mario). No second spend.', 'only' => 'normal'],
            ['key' => 'voluntary', 'label' => 'Voluntary', 'hint' => 'Adds a voluntary spend, kept out of expense totals and statements.'],
        ],
        'today' => now()->toDateString(),
        'yesterday' => now()->subDay()->toDateString(),
        'values' => $values,
    ];
@endphp

<form id="food-log-form" action="{{ route('food.store') }}" method="POST" autocomplete="off" novalidate
      class="xf mx-auto w-full max-w-3xl {{ $open ? '' : 'hidden' }}" data-food-form data-config='@json($config)' @if(request()->boolean('add')) data-autofocus @endif>
    @csrf
    <input type="hidden" name="is_snack" value="{{ $values['is_snack'] ? '1' : '0' }}" data-ff="is-snack">
    <input type="hidden" name="book" value="{{ $values['book'] }}" data-ff="book">
    @if($book)
        <input type="hidden" name="from_book" value="1">
    @endif
    <input type="hidden" name="my_part" data-ff="my-part" disabled>
    <input type="hidden" name="expense_mode" value="{{ $values['expense_mode'] }}" data-ff="mode">
    <input type="hidden" name="payment_method" data-ff="payment-method">
    <input type="hidden" name="add_another" value="0" data-ff="add-another">

    @if ($errors->any())
        <div class="xf-errors">
            <b>Please fix:</b>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Items, GST and totals --}}
    <div class="xf-sec">
        <div class="xf-food-line xf-line-hd" aria-hidden="true"><span>Item</span><span>Food category</span><span>Qty</span><span>Amount ₹</span><span></span></div>
        <div class="xf-lines" data-ff="items" data-fe-for="items"></div>
        <div class="mt-3 flex flex-wrap items-center gap-2.5">
            <button type="button" class="xf-btn" data-ff="add-item">+ Item <kbd class="xf-alt">Alt+N</kbd></button>
            <button type="button" class="xf-chip" data-ff="gst-chip" data-nav title="Include GST (Alt+X)"><span class="xf-box">✓</span>Include GST <kbd class="xf-alt">Alt+X</kbd></button>
            <div class="hidden" data-ff="gst-row">
                <input name="gst_amount" data-ff="gst" class="xf-inp" style="width:150px" type="text" inputmode="decimal" placeholder="GST ₹" aria-label="GST amount" disabled>
            </div>
        </div>
        <div class="xf-sum" data-ff="totals"></div>
    </div>

    {{-- Where, and snack / tea --}}
    <div class="xf-sec">
        <div class="xf-grid">
            <div class="xf-f">
                <div class="xf-l">Location / restaurant <span class="xf-opt">optional</span></div>
                <input name="location" data-ff="location" class="xf-inp" type="text" maxlength="100" placeholder="e.g. Mario, Canteen, Chai Point">
            </div>
            <div class="xf-row" data-row="snack" style="margin-top:auto">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="Snack / tea (Alt+S)"><span class="xf-ic"><x-nav-icon name="coffee" /></span><b>Snack / tea</b><span class="xf-s">counts in snack totals</span><kbd class="xf-alt">Alt+S</kbd><span class="xf-sw"></span></button>
            </div>
        </div>
    </div>

    {{-- Expense tracking, link and payment method --}}
    <div class="xf-sec">
        <div class="xf-f mb-4">
            <div class="xf-l">This food is <span class="xf-k">1–2 or ← →</span></div>
            <div class="xf-chips" data-ff="book-chips" data-fe-for="book" tabindex="0" data-nav aria-label="Normal or personal"></div>
        </div>
        <div class="xf-f">
            <div class="xf-l">Expense <span class="xf-k" data-ff="mode-keys"></span></div>
            <div class="xf-chips" data-ff="mode-chips" data-fe-for="expense_mode" tabindex="0" data-nav aria-label="Expense"></div>
            <p class="xf-hint" data-ff="mode-hint"></p>
        </div>
        <div class="xf-f mt-4 hidden" data-ff="link-wrap">
            <div class="xf-l">Under expense / group <span class="xf-k">Enter or type to search</span></div>
            <select name="parent_expense_id" data-ff="parent" class="xf-inp" aria-label="Under expense / group" disabled>
                <option value="">Pick the expense…</option>
                @foreach($parentExpenses as $parent)
                    <option value="{{ $parent->id }}"
                            data-date="{{ $parent->date->toDateString() }}"
                            data-amount="{{ $parent->totalAmount() }}"
                            data-remaining="{{ $parent->remaining_amount }}"
                            data-desc="{{ $parent->expenseGroup ? '['.$parent->expenseGroup->name.'] ' : '' }}{{ $parent->description }}"
                            @disabled($parent->remaining_amount <= 0)>
                        {{ $parent->expenseGroup ? '👥 '.$parent->expenseGroup->name.' · ' : '' }}{{ $parent->description }} · ₹{{ number_format($parent->remaining_amount, 2) }} left of ₹{{ number_format($parent->totalAmount(), 2) }} · {{ $parent->date->format('d M') }}
                    </option>
                @endforeach
            </select>
            <div class="xf-sum hidden" data-ff="link-info"></div>
        </div>
        <div class="xf-f mt-4 hidden" data-ff="pay-wrap">
            <div class="xf-l">Payment method <span class="xf-k" data-ff="pay-hint"></span></div>
            <div class="xf-chips" data-ff="pay-chips" data-fe-for="payment_method" tabindex="0" data-nav aria-label="Payment method"></div>
        </div>
        <div class="mt-4 hidden" data-ff="who-wrap">
            <div class="xf-f sm:max-w-xs">
                <div class="xf-l">Paid by</div>
                <select name="done_by" data-ff="done-by" class="xf-inp" aria-label="Paid by" disabled>
                    <option value="Me">Me</option>
                    @foreach($familyMembers as $member)
                        <option value="{{ $member }}" @selected($old('done_by') === $member)>{{ $member }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="xf-f mt-4 hidden" data-ff="part-wrap">
            <div class="xf-l">The part paid by me <span class="xf-k">1–3 or ← →</span></div>
            <div class="xf-chips" data-ff="part-chips" data-fe-for="my_part" tabindex="0" data-nav aria-label="The part paid by me"></div>
            <p class="xf-hint" data-ff="part-hint"></p>
        </div>
    </div>

    {{-- Date, time and More --}}
    <div class="xf-sec">
        <div class="xf-dtm">
            <div class="xf-f"><div class="xf-l">Date <span class="xf-k"><kbd>T</kbd> today · <kbd>Y</kbd> yesterday</span></div><input name="date" data-ff="date" type="date" class="xf-inp"></div>
            <div class="xf-f"><div class="xf-l">Time</div><input name="time" data-ff="time" type="time" class="xf-inp" data-now></div>
            <div class="xf-row" data-row="more">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="More (Alt+O)"><span class="xf-ic"><x-nav-icon name="more" /></span><b>More</b><span class="xf-s">notes</span><kbd class="xf-alt">Alt+O</kbd><span class="xf-sw"></span></button>
                <div class="xf-row-b" data-keep-enabled>
                    <div class="xf-l">Notes</div>
                    <textarea name="notes" data-ff="notes" rows="2" class="xf-inp" placeholder="Details & notes"></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="xf-save">
        <span class="xf-keys"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> save · hold <kbd>Alt</kbd> for shortcuts · <kbd>?</kbd> all</span>
        <button type="button" class="xf-btn big" data-ff="cancel">Cancel</button>
        <button type="button" class="xf-btn big" data-ff="save-another">Save &amp; add another</button>
        <button type="submit" class="xf-btn pri" data-ff="save">Save food</button>
        <div class="xf-msg" data-ff="msg" role="alert"></div>
    </div>
</form>
