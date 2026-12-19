@props([
    'kind' => 'normal',
    'mode' => 'create',
    'formId',
    'action',
    'method' => 'POST',
    'categories' => [],
    'paymentMethods' => [],
    'friends' => [],
    'parents' => [],
    'fuelVehicles' => null,
    'defaultFuelVehicle' => null,
    'familyMembers' => [],
    'record' => null,
    'values' => [],
    'title' => null,
    'myPartDefault' => '',
    'cancelUrl' => null,
    'approximate' => false,
])
{{-- Compact, keyboard-first Add / Edit expense form (UI redesign part 2). One layout for the Add and
     Edit pages of normal and personal expenses. resources/js/expense-form.js drives it:
     option rows that are off are disabled (not sent) and their has_* flag says 0, so the server drops them too.
     The Approximation section uses it too (approximate): the same form without the parent and the Petrol log. --}}
@php
    $isPersonal = $kind === 'personal';
    $tree = app(\App\Services\CategoryTreeService::class);
    $categories = collect($categories);
    $namesById = $categories->pluck('name', 'id');
    $methods = collect($paymentMethods)->reject(fn ($item) => strcasecmp($item, 'split') === 0)->values();
    $fuelVehicles = collect($fuelVehicles ?? []);
    $config = [
        'kind' => $kind,
        'mode' => $mode,
        'approximate' => $approximate,
        'methods' => $methods,
        'categories' => $categories->map(fn ($category) => [
            'id' => $category->id,
            'name' => $category->name,
            'parent' => $category->parent_id,
            'locked' => $tree->isProtected($category) || strcasecmp(trim($category->name), 'Me') === 0,
            'voluntary' => ! $isPersonal && (bool) $category->is_voluntary,
            'fuel' => ! $isPersonal && preg_match('/petrol|fuel|diesel/i', $category->name.' '.($category->parent_id ? ($namesById[$category->parent_id] ?? '') : '')) === 1,
        ])->values(),
        'friends' => collect($friends)->map(fn ($friend) => ['id' => $friend->id, 'name' => $friend->listName()])->values(),
        'today' => now()->toDateString(),
        'yesterday' => now()->subDay()->toDateString(),
        'values' => $values,
        'myPart' => $mode === 'create' ? $myPartDefault : 'none',
    ];
    // The expense being edited or made real is not counted twice
    $madeReal = $mode === 'create' ? app(\App\Services\ApproximateExpenseService::class)->find(auth()->id(), old('approx', request('approx'))) : null;
    $madeRealId = $madeReal instanceof \App\Models\PersonalExpense ? ($isPersonal ? $madeReal->id : $madeReal->expense_id) : ($isPersonal ? null : $madeReal?->id);
    $except = array_filter([$record?->id, $madeRealId]);
    $spendingLimits = app(\App\Services\SpendingLimitService::class);
    $config['limits'] = $spendingLimits->status(auth()->id(), $except, $kind);
    $config['categoryLimits'] = $spendingLimits->categoryStatus(auth()->id(), $kind, $except)
        ->map(fn (array $limit): array => [...$limit, 'label' => 'in '.$limit['label'].' '.$limit['when']]);
    $input = 'xf-inp';
@endphp

<form id="{{ $formId }}" action="{{ $action }}" method="POST" enctype="multipart/form-data" autocomplete="off" novalidate
      class="xf" data-expense-form data-config='@json($config)'>
    @csrf
    <input type="hidden" name="_method" value="{{ $method }}" data-xf="method">
    <input type="hidden" name="payment_method" data-xf="payment-method">
    <input type="hidden" name="new_subcategory" data-xf="new-sub" disabled>
    <input type="hidden" name="add_another" value="0" data-xf="add-another">
    <input type="hidden" name="_xf_action" data-xf="action">
    @if($mode === 'create' && is_string($approx = old('approx', request('approx'))))
        <input type="hidden" name="approx" value="{{ $approx }}">
    @endif
    @if($mode === 'create' && is_numeric(old('planned_id', request('planned'))))
        <input type="hidden" name="planned_id" value="{{ old('planned_id', request('planned')) }}">
    @endif

    @if($title)
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
            <h3 class="text-base font-bold text-slate-900" data-xf="title">{{ $title }}</h3>
            <div class="flex items-center gap-1.5">
                <button type="button" class="xf-btn" data-xf="keys-btn" title="Keyboard shortcuts">⌨ <kbd>?</kbd></button>
                <button type="button" class="h-8 w-8 rounded-full bg-slate-100 text-lg text-slate-500" data-xf="cancel" aria-label="Close">&times;</button>
            </div>
        </div>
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

    {{-- Amount, GST, description --}}
    <div class="xf-sec">
        <div class="xf-top">
            <div class="xf-f">
                <div class="xf-l">{{ $approximate ? 'About how much' : 'Amount' }} <span class="xf-k">Enter → next</span></div>
                <div class="xf-money"><input name="amount" data-xf="amount" class="{{ $input }}" type="text" inputmode="decimal" placeholder="0.00" @if($mode === 'create') autofocus @endif></div>
            </div>
            <button type="button" class="xf-chip" data-xf="gst-chip" data-nav title="Include GST (Alt+X)"><span class="xf-box">✓</span>Include GST <kbd class="xf-alt">Alt+X</kbd></button>
            {{-- Shown under the row, but before Description for Enter and Tab: Alt+X → GST → Description --}}
            <div data-xf="gst-row" class="xf-gst hidden flex-wrap items-end gap-3">
                <div class="xf-f">
                    <div class="xf-l">GST amount</div>
                    <input name="gst_amount" data-xf="gst" class="{{ $input }}" style="max-width:150px" type="text" inputmode="decimal" placeholder="0.00" disabled>
                </div>
                <span class="xf-hint" style="margin:0 0 10px" data-xf="gst-total"></span>
            </div>
            <div class="xf-f xf-f-wide">
                <div class="xf-l">Description @if($isPersonal)<span class="xf-opt">optional</span>@endif</div>
                <input name="description" data-xf="description" class="{{ $input }}" type="text" maxlength="255" placeholder="{{ $isPersonal ? 'e.g. Hotel with family, Spotify' : 'e.g. Surya Bakery, Lunch, Petrol…' }}">
            </div>
            <x-recurring.hint :book="$kind" :except="$record?->id" :note="old('amount_change_note', $record?->amount_change_note)" />
            <p class="xf-limits" data-xf="limits" aria-live="polite" hidden></p>
        </div>
        <input type="hidden" name="has_gst" value="0" data-xf="has-gst">
    </div>

    {{-- Category, subcategory, payment type --}}
    <div class="xf-sec">
        <div class="xf-grid xf-cp">
            <div class="xf-f">
                <div class="xf-l"><span>Category <span class="xf-k">Enter or type to search</span></span><a href="{{ route('settings.index') }}#categories" target="_blank" rel="noopener" class="xf-link" tabindex="-1">Manage</a></div>
                <select name="category_id" data-xf="category" data-ss-stay class="{{ $input }}" aria-label="Category">
                    <option value="">Choose a category</option>
                    <x-category-options :categories="$categories" :selected="$values['category_id'] ?? null" :show-voluntary="! $isPersonal" />
                </select>
                <div class="xf-substrip hidden" data-xf="sub-wrap" data-fe-for="new_subcategory">
                    <span class="xf-tag">Sub</span>
                    <div class="min-w-0 flex-1">
                        <div class="xf-chips" data-xf="sub-chips" tabindex="0" data-nav aria-label="Subcategory"></div>
                        <div class="mt-1.5 hidden flex-wrap items-center gap-1.5" data-xf="sub-add">
                            <input class="{{ $input }} xf-sm" data-xf="sub-new" style="max-width:220px" maxlength="80" type="text">
                            <span class="xf-hint" style="margin:0"><kbd>Enter</kbd> add · <kbd>Esc</kbd> cancel</span>
                        </div>
                        <div class="xf-keyhint"><kbd>0</kbd> none · <kbd>1</kbd>–<kbd>9</kbd> pick · <kbd>+</kbd> new · <kbd>Enter</kbd> done · <kbd>Esc</kbd> back to category</div>
                        <div class="xf-hint hidden" data-xf="sub-locked"></div>
                    </div>
                </div>
            </div>
            <div class="xf-f">
                <div class="xf-l">Payment type <span class="xf-k" data-xf="pay-hint"></span></div>
                <div class="xf-chips" data-xf="pay-chips" data-fe-for="payment_method" tabindex="0" data-nav aria-label="Payment type"></div>
            </div>
        </div>

        @if(! $isPersonal && $mode === 'create' && $fuelVehicles->isNotEmpty())
            <div class="xf-fuel hidden" data-xf="fuel">
                <label class="xf-check" style="padding:0"><input type="checkbox" name="log_fuel" value="1" data-xf="log-fuel" data-nav> <span class="inline-flex items-center gap-1.5"><span class="xf-ic"><x-nav-icon name="fuel" /></span><b>Also log this fill in Petrol</b></span></label>
                <div class="xf-fuel-g" data-xf="fuel-fields" data-fe-for="fuel">
                    <select name="fuel_vehicle_id" class="{{ $input }} xf-sm" aria-label="Vehicle">
                        @foreach($fuelVehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" @selected($defaultFuelVehicle?->id === $vehicle->id)>{{ $vehicle->typeIcon() }} {{ $vehicle->label() }}</option>
                        @endforeach
                    </select>
                    <input name="fuel_litres" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="Litres *">
                    <input name="fuel_odometer" class="{{ $input }} xf-sm" type="text" inputmode="numeric" placeholder="Odometer km">
                    <input name="fuel_station" class="{{ $input }} xf-sm" type="text" maxlength="150" placeholder="Petrol bunk">
                </div>
            </div>
        @endif

        @if($isPersonal)
            <div class="xf-grid mt-2.5">
                <div data-xf="done-by-wrap">
                    <div class="xf-l">Done by</div>
                    <select name="done_by" data-xf="done-by" class="{{ $input }}" aria-label="Done by">
                        <option value="Me">Me</option>
                        @foreach($familyMembers as $member)
                            <option value="{{ $member->name }}">{{ $member->name }}{{ $member->relationship ? ' ('.$member->relationship.')' : '' }}</option>
                        @endforeach
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div>
                    <div class="xf-l">Done to <span class="xf-opt">optional</span></div>
                    <select name="done_to" data-xf="done-to" class="{{ $input }}" aria-label="Done to">
                        <option value="">None / Self</option>
                        <option value="Me">Me (Self)</option>
                        <option value="Family (all)">Family (all)</option>
                        @foreach($familyMembers as $member)
                            <option value="{{ $member->name }}">{{ $member->name }}{{ $member->relationship ? ' ('.$member->relationship.')' : '' }}</option>
                        @endforeach
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
        @endif
    </div>

    {{-- Option rows: tiles side by side; one that is on opens across the full width --}}
    <div class="xf-sec">
        <div class="xf-opts">
        <div class="xf-row" data-row="change">
            <button type="button" class="xf-row-h" data-nav data-row-toggle title="Change received: you gave more than the cost and got the rest back (Alt+R)"><span class="xf-ic"><x-nav-icon name="rotate-ccw" /></span><b>Change received</b><kbd class="xf-alt">Alt+R</kbd><span class="xf-sw"></span></button>
            <input type="hidden" name="has_change" value="0" data-row-flag>
            <div class="xf-row-b">
                <div class="xf-grid xf-g3">
                    <div><div class="xf-l" data-xf="gave-label">You gave</div><input data-xf="gave" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="0.00" aria-label="What was given"></div>
                    <div><div class="xf-l">Change back</div><input name="change_received" data-xf="change" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="0.00"></div>
                    <div><div class="xf-l">Came back by</div>
                        <select name="change_method" data-xf="change-method" class="{{ $input }} xf-sm" aria-label="Came back by">
                            <option value="">Same way I paid</option>
                            @foreach($methods as $item)
                                <option value="{{ $item }}">{{ $item }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @if($isPersonal)
                    <div class="xf-grid xf-g3 mt-3">
                        <div><div class="xf-l">Somebody added <span class="xf-opt">optional</span></div><input name="change_added_amount" data-xf="added" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="0.00" aria-label="Amount added"></div>
                        <div><div class="xf-l">Who added it</div>
                            <select name="change_added_by" data-xf="added-by" class="{{ $input }} xf-sm" aria-label="Who added it">
                                <option value="Me">Me</option>
                                @foreach($familyMembers as $member)
                                    <option value="{{ $member->name }}">{{ $member->name }}</option>
                                @endforeach
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                @endif
                <button type="button" class="xf-btn mt-3" data-xf="was-given" hidden></button>
                <p class="xf-hint" data-xf="change-calc">The amount stays the real cost. Enter what you gave or the change, the other is worked out. Not an income.</p>
            </div>
        </div>

        <div class="xf-row" data-row="split">
            <button type="button" class="xf-row-h" data-nav data-row-toggle title="Pay with more than one method, e.g. UPI + Cash. Same as payment type Split (Alt+M)"><span class="xf-ic"><x-nav-icon name="credit-card" /></span><b>More than one method</b><kbd class="xf-alt">Alt+M</kbd><span class="xf-sw"></span></button>
            <input type="hidden" name="add_group_expense" value="0" data-row-flag>
            <div class="xf-row-b">
                <div class="xf-line xf-line-hd"><span>Amount given</span><span>Method</span><span>Change back</span><span></span></div>
                <div class="xf-lines" data-xf="lines" data-fe-for="group_expenses"></div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="xf-btn" data-xf="add-line">+ Payment line <kbd class="xf-alt">Alt+L</kbd></button>
                    <span class="xf-hint" style="margin:0" data-xf="lines-hint"></span>
                </div>
            </div>
        </div>

        @if($isPersonal)
            <div class="xf-row" data-row="people">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="Several people paid: anyone, each any amount (Alt+P)"><span class="xf-ic"><x-nav-icon name="users" /></span><b>Several people paid</b><kbd class="xf-alt">Alt+P</kbd><span class="xf-sw"></span></button>
                <input type="hidden" name="has_people" value="0" data-row-flag>
                <div class="xf-row-b">
                    <div class="xf-lines" data-xf="people" data-fe-for="people" style="gap:8px"></div>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" class="xf-btn xf-btn-dash" data-xf="add-person">+ Add person</button>
                        <span class="xf-hint" style="margin:0">For each person: what they gave. The change is worked out and goes to who gave most; correct it if it went to somebody else.</span>
                    </div>
                    <div class="xf-sum" data-xf="people-sum"></div>
                </div>
            </div>
        @endif

        @if($isPersonal && $mode === 'create')
            {{-- Shown when there is change; saved as a money move in Family money (KeptChangeService) --}}
            <div class="xf-kept" data-xf="kept" hidden>
                <div class="xf-grid">
                    <div><div class="xf-l">Who kept the change</div>
                        <select name="change_kept_by" data-xf="kept-by" class="{{ $input }} xf-sm" aria-label="Who kept the change" disabled>
                            <option value="">Who gave the money</option>
                            <option value="Me">Me</option>
                            @foreach($familyMembers as $member)
                                <option value="{{ $member->name }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="xf-check" data-xf="kept-income-wrap" hidden><input type="checkbox" name="change_is_income" value="1" data-xf="kept-income" data-nav disabled><span>Also my income<small>else it is only a money move, and can be given back</small></span></label>
                </div>
            </div>
        @endif

        @unless($isPersonal)
            <div class="xf-row" data-row="combo">
                <button type="button" class="xf-row-h" data-nav data-row-toggle title="Record as combination: paid together with friends, who paid what (Alt+C)"><span class="xf-ic"><x-nav-icon name="users" /></span><b>Combination</b><kbd class="xf-alt">Alt+C</kbd><span class="xf-sw"></span></button>
                <input type="hidden" name="has_payers" value="0" data-row-flag>
                <div class="xf-row-b">
                    <input type="hidden" name="record_as_combination" value="1">
                    <div class="xf-lines" data-xf="payers" data-fe-for="splits" style="gap:8px"></div>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" class="xf-btn xf-btn-dash" data-xf="add-payer">+ Add payer <kbd class="xf-alt">Alt+A</kbd></button>
                        <span class="xf-hint" style="margin:0">a saved friend, or someone just for this bill</span>
                    </div>
                    <div class="xf-pcard me">
                        <div class="xf-pc-h"><b>You (Me)</b><span class="xf-hint" style="margin:0">paid with the Payment type above</span></div>
                        <div class="xf-pc-g2">
                            <label><span>Your share (₹) <i>optional in combination</i></span><input name="split_my_share" data-xf="my-share" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="0.00"></label>
                            <label><span>Amount paid by you (₹)</span><input name="split_paid_by_me_amount" data-xf="my-paid" class="{{ $input }} xf-sm" type="text" inputmode="decimal" placeholder="0.00"></label>
                        </div>
                    </div>
                    <div class="xf-mini" data-xf="quick">
                        <button type="button" data-q="equal">Equal split</button>
                        <button type="button" data-q="mine">All mine</button>
                        <button type="button" data-q="friends">All friends</button>
                        <button type="button" data-q="ipaid">I paid all</button>
                        <button type="button" data-q="fpaid">Friends paid all</button>
                        <button type="button" data-q="own">Each paid own share</button>
                        <button type="button" data-q="combo">Combination (shares = paid)</button>
                    </div>
                    <div class="xf-sum" data-xf="combo-sum"></div>
                </div>
            </div>
        @endunless
        </div>
    </div>

    {{-- Date, time and More on one row --}}
    <div class="xf-sec">
        <div class="xf-dtm">
            <div class="xf-f"><div class="xf-l">Date <span class="xf-k"><kbd>T</kbd> today · <kbd>Y</kbd> yesterday</span></div><input name="date" data-xf="date" type="date" class="{{ $input }}"></div>
            <div class="xf-f"><div class="xf-l">Time</div><input name="time" data-xf="time" type="time" class="{{ $input }}" @if($mode === 'create') data-now @endif></div>
        <div class="xf-row" data-row="more">
            <button type="button" class="xf-row-h" data-nav data-row-toggle title="More (Alt+O)"><span class="xf-ic"><x-nav-icon name="more" /></span><b>More</b><span class="xf-s">{{ $isPersonal ? 'photos · notes · also record as normal' : ($mode === 'create' && ! $approximate ? 'parent · voluntary · unlogged · photos · notes' : 'voluntary · unlogged · photos · notes') }}</span><kbd class="xf-alt">Alt+O</kbd><span class="xf-sw"></span></button>
            <div class="xf-row-b" data-keep-enabled>
                @if(! $isPersonal && $mode === 'create' && ! $approximate)
                    <div class="mb-2">
                        <div class="xf-l">Under parent expense <span class="xf-k">optional</span></div>
                        <select name="parent_id" data-xf="parent" class="{{ $input }}" aria-label="Under parent expense">
                            <option value="">None</option>
                            @foreach($parents as $parent)
                                <option value="{{ $parent->id }}">{{ $parent->description }} · ₹{{ $parent->totalAmount() }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @unless($isPersonal)
                    <label class="xf-check"><input type="checkbox" name="is_voluntary" value="1" data-xf="voluntary" data-nav><span>Voluntary spend<small>saved separately from expense totals and statements</small></span></label>
                    <label class="xf-check"><input type="checkbox" name="is_unlogged" value="1" data-xf="unlogged" data-nav><span>Unlogged (forgotten long ago)<small>own Unlogged list, left out of the Daily Cash Register</small></span></label>
                @endunless
                <div class="mt-1.5">
                    <div class="xf-l">Receipt photo</div>
                    <input type="file" name="receipt_image" accept="image/*" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white">
                    {{ $receipt ?? '' }}
                    <x-attachments-field class="mt-2" :record="$record" />
                </div>
                @if($isPersonal)
                    <div class="mt-1.5">
                        <div class="xf-l">The part paid by me</div>
                        <select name="my_part" data-xf="my-part" class="{{ $input }}" aria-label="The part paid by me">
                            @if($mode === 'create')
                                <option value="">Ask me when I save</option>
                            @endif
                            <option value="adjustment">Adjustment: leaves my balance, not a normal expense</option>
                            <option value="expense">Normal expense too</option>
                            <option value="none">Neither: only this personal expense</option>
                        </select>
                        <p class="xf-hint">Pick what is used first in <a href="{{ route('settings.index') }}#choices" target="_blank" rel="noopener" class="xf-link">Settings, My choices</a>.</p>
                    </div>
                @endif
                <div class="mt-1.5"><div class="xf-l">Notes</div><textarea name="notes" data-xf="notes" rows="2" class="{{ $input }}" placeholder="Additional details…"></textarea></div>
            </div>
        </div>
    </div>
    </div>

    @if(! $isPersonal && $mode === 'edit' && ! $approximate)
        <div class="xf-sec">
            <div class="xf-l">Reason for change <span class="xf-k">required</span></div>
            <input name="reason" data-xf="reason" type="text" class="{{ $input }}" placeholder="Why is this being updated?">
        </div>
    @endif

    @if($isPersonal && $mode === 'create')
        <dialog class="bulk-dialog xf-part-ask" data-xf="part-ask" aria-labelledby="{{ $formId }}-part">
            <div class="bulk-dialog-head">
                <h2 id="{{ $formId }}-part">You paid <span data-xf="part-amount"></span>. What should happen with it?</h2>
                <button type="button" class="bulk-x" data-part-close aria-label="Back to the form">&times;</button>
            </div>
            <div class="xf-part">
                <button type="button" data-part="adjustment"><b>Adjustment</b><small>It leaves your balance and shows in the Daily Cash Register as an adjustment. It is not counted as a normal expense.</small></button>
                <button type="button" data-part="expense"><b>File as normal expense</b><small>It is also added to your normal expenses, linked to this one. It leaves your balance too.</small></button>
                <button type="button" data-part="none"><b>Cancel, only save this</b><small>The personal expense is saved. Your balance and register do not change.</small></button>
            </div>
            <p class="bulk-hint">To stop this question, pick one in Settings, My choices.</p>
        </dialog>
    @endif

    <div class="xf-save">
        <span class="xf-keys"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> save · hold <kbd>Alt</kbd> for shortcuts · <kbd>?</kbd> all</span>
        @if($cancelUrl)
            <a href="{{ $cancelUrl }}" class="xf-btn big" data-xf="cancel">Cancel</a>
        @else
            <button type="button" class="xf-btn big" data-xf="cancel">Cancel</button>
        @endif
        @if($mode === 'create')
            <button type="button" class="xf-btn big" data-xf="save-another">Save &amp; add another</button>
        @endif
        <button type="submit" class="xf-btn pri" data-xf="save">{{ $approximate ? 'Save approximate' : ($mode === 'edit' ? 'Update expense' : 'Save expense') }}</button>
        <div class="xf-msg" data-xf="msg" role="alert"></div>
    </div>
</form>
