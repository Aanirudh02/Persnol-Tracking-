{{-- Opened by buttons with data-rec-open (resources/js/recurring.js, initMove) --}}
<dialog id="rec-move" class="bulk-dialog" aria-labelledby="rec-move-title">
    <form method="POST" action="" novalidate data-rec-move>
        @csrf
        <input type="hidden" name="returns_move_id">
        <div class="bulk-dialog-head">
            <h2 id="rec-move-title" data-rec-name></h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <div class="grid grid-cols-2 gap-3" data-move="people">
            <label><span class="bulk-label">Given by</span>
                <select name="from" data-native class="bulk-field mt-1">
                    <option value="">Choose</option>
                    @foreach($members as $person)
                        <option value="{{ $person->id }}" data-income="{{ (int) $person->add_to_income }}">{{ $person->name }}</option>
                    @endforeach
                    <option value="me">Me</option>
                    <option value="outside">Outside (salary, pension)</option>
                </select>
            </label>
            <label><span class="bulk-label">Taken by</span>
                <select name="to" data-native class="bulk-field mt-1">
                    <option value="">Choose</option>
                    @foreach($members as $person)
                        <option value="{{ $person->id }}" data-expense="{{ (int) $person->add_to_expense }}">{{ $person->name }}</option>
                    @endforeach
                    <option value="me">Me</option>
                </select>
            </label>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <label><span class="bulk-label">Amount</span><input type="text" inputmode="decimal" name="amount" required class="bulk-field mt-1" autocomplete="off" placeholder="0.00"></label>
            <label><span class="bulk-label">Date</span><input type="date" name="date" required class="bulk-field mt-1"></label>
        </div>
        <label><span class="bulk-label">Payment method</span>
            <select name="payment_method" data-native class="bulk-field mt-1">
                @foreach($paymentMethods as $method)
                    <option value="{{ $method }}">{{ $method }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2" data-move="linked">
            <input type="checkbox" name="is_linked" value="1" class="h-4 w-4 accent-slate-900">
            <span class="text-sm font-semibold text-slate-800"><span data-move="income">Add to my Income</span><span data-move="expense">Add to my normal expenses</span></span>
        </label>
        <div data-move="category">
            <span class="bulk-label">Category</span>
            <select name="category_id" class="bulk-field mt-1" aria-label="Category">
                <option value="">Choose</option>
                <x-category-options :categories="$categories" />
            </select>
        </div>
        <label><span class="bulk-label">Note <small>optional</small></span><input type="text" name="notes" maxlength="255" class="bulk-field mt-1" autocomplete="off"></label>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Save</button>
        </div>
    </form>
</dialog>

<dialog id="rec-member" class="bulk-dialog" aria-labelledby="rec-member-title">
    <form method="POST" action="" novalidate>
        @csrf
        <div class="bulk-dialog-head">
            <h2 id="rec-member-title" data-rec-name></h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <p class="text-sm text-slate-600">How much money did they have, and on which morning? Money moves and spending from that day on are counted.</p>
        <div class="grid grid-cols-2 gap-3">
            <label><span class="bulk-label">Started with</span><input type="number" name="opening_balance" step="0.01" inputmode="decimal" class="bulk-field mt-1" autocomplete="off" placeholder="Not set"></label>
            <label><span class="bulk-label">On</span><input type="date" name="opening_as_of" class="bulk-field mt-1"></label>
        </div>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2"><input type="checkbox" name="add_to_income" value="1" class="h-4 w-4 accent-slate-900"><span class="text-sm font-semibold text-slate-800">Money they give me is my Income</span></label>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2"><input type="checkbox" name="add_to_expense" value="1" class="h-4 w-4 accent-slate-900"><span class="text-sm font-semibold text-slate-800">Money I give them is my normal expense</span></label>
        <p class="text-xs text-slate-500">These only fill in the tick on a new money move. You can change it each time.</p>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Save</button>
        </div>
    </form>
</dialog>

<dialog id="rec-hand" class="bulk-dialog" aria-labelledby="rec-hand-title">
    <form method="POST" action="" novalidate>
        @csrf
        <div class="bulk-dialog-head">
            <h2 id="rec-hand-title"><span data-rec-name></span>: money in hand</h2>
            <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
        </div>
        <p class="text-sm text-slate-600">Type what they really have. If the app worked out another amount, the difference is written as a correction on that day. Older lines stay.</p>
        <div class="grid grid-cols-2 gap-3">
            <label><span class="bulk-label">Has</span><input type="number" name="in_hand" required step="0.01" inputmode="decimal" class="bulk-field mt-1" autocomplete="off" data-fe-msg="Enter the amount."></label>
            <label><span class="bulk-label">On</span><input type="date" name="counted_on" required max="{{ today()->toDateString() }}" class="bulk-field mt-1"></label>
        </div>
        <label><span class="bulk-label">Note <small>optional</small></span><input type="text" name="notes" maxlength="255" class="bulk-field mt-1" autocomplete="off"></label>
        <div class="bulk-dialog-foot">
            <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
            <button type="submit" class="bulk-btn rec-dark">Save</button>
        </div>
    </form>
</dialog>
