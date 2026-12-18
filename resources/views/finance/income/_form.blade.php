{{-- Keyboard-first Add / Edit income form, in the same style as the expense form (.xf).
     resources/js/income-form.js drives it: Enter moves to the next field and never saves;
     Ctrl+Enter saves. Payment method and tally option are chips (1–9, ← →); "Don't carry to next day"
     and "More" are option rows (Alt+K, Alt+O). Payment method, tally_mode and keep_separate are hidden
     inputs the chips and rows keep up to date. --}}
@php
    /** @var \App\Models\Income|null $income */
    $income ??= null;
    $isEdit = $income !== null;
    // An unsaved copy: Duplicate and Add again
    $income ??= $prefill ?? null;
    $methods = collect($paymentMethods)->reject(fn ($item) => strcasecmp($item, 'split') === 0)->values();
    $currentMethod = old('payment_method', $income?->payment_method);
    if (filled($currentMethod) && ! $methods->contains($currentMethod)) {
        $methods->push($currentMethod);
    }
    $currentSource = old('source', $income?->source);
    $tallyModes = [
        'tally_current' => ['Tally current', 'Pays for expenses you already recorded.'],
        'tally_future' => ['Tally for future', 'Kept aside to pay for expenses you record later.'],
        'separate' => ['Standalone', 'Not used to pay for expenses. Does not change the cash register.'],
    ];
    $keepSeparate = (bool) old('keep_separate', $income?->keep_separate);
    $categoryId = old('category_id', $income?->category_id);
    $notes = old('notes', $income?->notes);
    $config = [
        'mode' => $isEdit ? 'edit' : 'create',
        'methods' => $methods->values(),
        'method' => $currentMethod ?: ($methods->first() ?? 'Cash'),
        'tallyModes' => collect($tallyModes)->map(fn ($mode, $key) => ['key' => $key, 'label' => $mode[0], 'hint' => $mode[1]])->values(),
        'tallyMode' => old('tally_mode', $income?->tally_mode ?? 'separate'),
        'today' => now()->toDateString(),
        'yesterday' => now()->subDay()->toDateString(),
    ];
@endphp

<form id="{{ $formId }}" action="{{ $action }}" method="POST" enctype="multipart/form-data" autocomplete="off" novalidate
      class="xf" data-income-form data-config='@json($config)'>
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif
    <input type="hidden" name="payment_method" value="{{ $config['method'] }}" data-if="payment-method">
    <input type="hidden" name="tally_mode" value="{{ $config['tallyMode'] }}" data-if="tally-mode">
    <input type="hidden" name="keep_separate" value="{{ $keepSeparate ? '1' : '0' }}" data-if="keep-separate">
    <input type="hidden" name="add_another" value="0" data-if="add-another">
    @if(! $isEdit && is_numeric(old('planned_id', request('planned'))))
        <input type="hidden" name="planned_id" value="{{ old('planned_id', request('planned')) }}">
    @endif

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

    {{-- Amount and description --}}
    <div class="xf-sec">
        <div class="xf-top2">
            <div class="xf-f">
                <div class="xf-l">Amount <span class="xf-k">Enter → next</span></div>
                <div class="xf-money"><input name="amount" data-if="amount" class="xf-inp" type="text" inputmode="decimal" placeholder="0.00" value="{{ old('amount', $income?->amount) }}" @unless($isEdit) autofocus @endunless></div>
            </div>
            <div class="xf-f">
                <div class="xf-l">Description <span class="xf-opt">optional</span></div>
                <input name="description" data-if="description" class="xf-inp" type="text" maxlength="255" placeholder="e.g. Pocket money from Dad, Salary" @if(request()->filled('from')) data-select @endif value="{{ old('description', $income?->description) }}">
            </div>
            <x-recurring.hint book="income" :except="$isEdit ? $income->id : null" :with-reason="false" />
        </div>
    </div>

    {{-- Source and payment method --}}
    <div class="xf-sec">
        <div class="xf-grid xf-cp">
            <div class="xf-f">
                <div class="xf-l"><span>Source <span class="xf-k">Enter or type to search</span></span><a href="{{ route('settings.index') }}#income" target="_blank" rel="noopener" class="xf-link" tabindex="-1">Manage</a></div>
                <select name="source" data-if="source" class="xf-inp" aria-label="Source" required>
                    @if(filled($currentSource) && ! in_array($currentSource, $incomeSources, true))
                        <option value="{{ $currentSource }}" selected>{{ $currentSource }}</option>
                    @endif
                    @foreach($incomeSources as $source)
                        <option value="{{ $source }}" @selected($currentSource === $source)>{{ $source }}</option>
                    @endforeach
                </select>
            </div>
            <div class="xf-f">
                <div class="xf-l">Payment method <span class="xf-k" data-if="pay-hint"></span></div>
                <div class="xf-chips" data-if="pay-chips" data-fe-for="payment_method" tabindex="0" data-nav aria-label="Payment method"></div>
            </div>
        </div>
    </div>

    {{-- Date and time --}}
    <div class="xf-sec">
        <div class="xf-dtm xf-dt2">
            <div class="xf-f"><div class="xf-l">Date <span class="xf-k"><kbd>T</kbd> today · <kbd>Y</kbd> yesterday</span></div><input name="date" data-if="date" type="date" class="xf-inp" value="{{ old('date', $income?->date ? \Carbon\Carbon::parse($income->date)->format('Y-m-d') : now()->toDateString()) }}"></div>
            <div class="xf-f"><div class="xf-l">Time</div><input name="time" data-if="time" type="time" class="xf-inp" value="{{ old('time', $income?->time ? substr($income->time, 0, 5) : '') }}" @unless($isEdit) data-now @endunless></div>
        </div>
    </div>

    {{-- Tally option, then Don't carry to next day and More --}}
    <div class="xf-sec">
        <div class="xf-f">
            <div class="xf-l">Tally option <span class="xf-k">1–3 or ← →</span></div>
            <div class="xf-chips" data-if="tally-chips" tabindex="0" data-nav aria-label="Tally option"></div>
            <p class="xf-hint" data-if="tally-hint"></p>
        </div>
        <div class="xf-opts" style="margin-top:16px">
        <div class="xf-row @if($keepSeparate) open @endif" data-row="keep">
            <button type="button" class="xf-row-h" data-nav data-row-toggle title="Don't carry to next day (Alt+K)"><span class="xf-ic"><x-nav-icon name="calendar" /></span><b>Don't carry to next day</b><span class="xf-s">Daily Cash Register</span><kbd class="xf-alt">Alt+K</kbd><span class="xf-sw"></span></button>
            <div class="xf-row-b">
                <p class="xf-hint" style="margin:0">Counts on its own day only. From the next day the opening balance is lower by this amount.</p>
            </div>
        </div>
            <div class="xf-row @if($categoryId || filled($notes) || ($isEdit && $income->attachments->isNotEmpty())) open @endif" data-row="more">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="More (Alt+O)"><span class="xf-ic"><x-nav-icon name="more" /></span><b>More</b><span class="xf-s">category · screenshots · notes</span><kbd class="xf-alt">Alt+O</kbd><span class="xf-sw"></span></button>
                <div class="xf-row-b">
                    <div class="xf-l">Category <span class="xf-opt">optional</span></div>
                    <select name="category_id" data-if="category" class="xf-inp" aria-label="Category">
                        <option value="">None</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <x-attachments-field class="mt-3" label="Screenshots or photos (optional)" :record="$isEdit ? $income : null" />
                    <div class="mt-3"><div class="xf-l">Notes</div><textarea name="notes" data-if="notes" rows="2" class="xf-inp" placeholder="Additional details…">{{ $notes }}</textarea></div>
                </div>
            </div>
        </div>
    </div>

    <div class="xf-save">
        <span class="xf-keys"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> save · hold <kbd>Alt</kbd> for shortcuts · <kbd>?</kbd> all</span>
        <a href="{{ route('income.index') }}" class="xf-btn big" data-if="cancel">Cancel</a>
        @unless($isEdit)
            <button type="button" class="xf-btn big" data-if="save-another">Save &amp; add another</button>
        @endunless
        <button type="submit" class="xf-btn pri" data-if="save">{{ $isEdit ? 'Update income' : 'Save income' }}</button>
        <div class="xf-msg" data-if="msg" role="alert"></div>
    </div>
</form>
