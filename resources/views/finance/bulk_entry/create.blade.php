<x-app-layout title="Bulk Entry">
    @php
        $typeLabels = ['expense' => 'Expense', 'personal' => 'Personal', 'income' => 'Income'];
        $defaultSource = $incomeSources[0];
        $oldRows = old('rows');
        $rows = is_array($oldRows) && $oldRows !== []
            ? $oldRows
            : collect(range(0, 4))->mapWithKeys(fn (int $i) => [$i => ['type' => 'expense', 'date' => now()->toDateString()]])->all();
        $nextIndex = (int) collect(array_keys($rows))->map(fn ($key) => (int) $key)->max() + 1;
        $rowShared = compact('categoriesByType', 'paymentMethods', 'incomeSources', 'familyMembers', 'defaultSource');
    @endphp

    <div class="space-y-5">
        <x-money-tabs active="bulk" />

        <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Bulk add expense &amp; income</h1>
                <p class="text-xs text-slate-500">A sheet you fill with the keyboard. Enter moves to the next cell; at the end of a row it goes to the next row (a new one is added). Empty rows are skipped. If any row has a problem, nothing is saved and that row is marked.</p>
            </div>
            <button type="button" data-bk="keys" class="bk-btn self-start sm:self-auto">⌨ Shortcuts <kbd>?</kbd></button>
        </div>

        @if($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                <p class="font-bold">Nothing was saved. Fix these rows:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach($errors->getMessages() as $key => $messages)
                        @php preg_match('/^rows\.(\d+)\./', $key, $m); @endphp
                        <li>{{ isset($m[1]) ? 'Row '.((int) $m[1] + 1).': ' : '' }}{{ $messages[0] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('bulk-entry.store') }}" id="bulk-entry-form" class="bk-card" data-bulk-entry
              data-config="{{ json_encode(['nextIndex' => $nextIndex, 'paymentMethods' => $paymentMethods, 'incomeSources' => $incomeSources, 'defaultSource' => $defaultSource, 'currentBalances' => $currentBalances, 'today' => now()->toDateString()]) }}">
            @csrf
            <div class="bk-bar">
                <div class="bk-seg" data-bk="views" role="tablist" aria-label="View">
                    <button type="button" data-view="expense">💸 Expense</button>
                    <button type="button" data-view="personal">👪 Personal</button>
                    <button type="button" data-view="income">💰 Income</button>
                    <button type="button" data-view="all" class="on">🧾 All in one</button>
                </div>
                <span class="bk-newtype" data-bk="new-type-wrap">
                    <span class="bk-hint">new rows as</span>
                    <span class="bk-seg" data-bk="new-type">
                        @foreach($typeLabels as $value => $label)
                            <button type="button" data-new-type="{{ $value }}" class="{{ $value === 'expense' ? 'on' : '' }}">{{ $label }}</button>
                        @endforeach
                    </span>
                </span>
                <span class="flex-1"></span>
                <button type="button" data-bk="add" class="bk-btn">+ Row <kbd>Alt+N</kbd></button>
                <button type="button" data-bk="add5" class="bk-btn">+ 5 rows</button>
                <button type="button" data-bk="paste-toggle" class="bk-btn">📋 Paste a list</button>
            </div>

            <div data-bk="paste" class="bk-paste hidden">
                <p>One entry per line: <code>description, amount, method</code> (method optional, e.g. <code>Tea, 20, Cash</code>). For income, include the source to pick it, e.g. <code>Salary, 25000, UPI</code>. Lines are added as the "new rows" type.</p>
                <textarea data-bk="paste-text" rows="3" class="bk-inp font-mono" placeholder="Auto fare, 60, Cash&#10;Groceries, 450, UPI"></textarea>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="font-semibold text-slate-600">dated
                        <input type="date" data-bk="paste-date" value="{{ now()->toDateString() }}" class="bk-inp ml-1 w-auto!">
                    </label>
                    <button type="button" data-bk="paste-add" class="bk-btn pri">Add lines</button>
                </div>
            </div>

            <div class="bk-wrap">
                <table class="bk" data-bk="table" data-view="all">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th class="bk-col-type">Type</th>
                            <th>Date</th>
                            <th>Description</th>
                            <th data-bk="cat-head">Category / source</th>
                            <th>Amount ₹</th>
                            <th>Method</th>
                            <th class="bk-col-tally">Tally (income)</th>
                            <th>Options</th>
                            <th></th>
                        </tr>
                    </thead>
                    @foreach($rows as $index => $row)
                        @include('finance.bulk_entry._row', [
                            'index' => $index,
                            'row' => $row,
                            'rowType' => in_array($row['type'] ?? 'expense', array_keys($typeLabels), true) ? $row['type'] : 'expense',
                        ] + $rowShared)
                    @endforeach
                    <tbody data-bk="empty" class="hidden">
                        <tr><td colspan="10" class="bk-empty">No <span data-bk="empty-type"></span> rows yet. Press <kbd>Alt+N</kbd> or <b>+ Row</b>.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="bk-tally-note" data-bk="tally-note">
                💰 <b>Income rows:</b> "Tally current expenses" (default) matches this income against your expenses that are not tallied yet, the same as the Tally option on the Income form. "Tally for future" keeps it for expenses to come; "Standalone" leaves it on its own.
            </div>

            <div class="bk-foot">
                <div class="bk-tot" data-total="expense">Expenses<b>₹0.00</b></div>
                <div class="bk-tot" data-total="personal">Personal<b>₹0.00</b></div>
                <div class="bk-tot" data-total="income">Income<b>₹0.00</b></div>
                <div class="bk-tot" data-total="tallied">Tallied to current expenses<b>₹0.00</b></div>
                <div class="bk-tot" data-total="rows">Rows<b>0</b></div>
                <div class="bk-balances" data-bk="balances"></div>
                <span data-bk="status" class="bk-pill ok">✓ ready</span>
                <span data-bk="undo" class="bk-undo hidden"><span data-bk="undo-text"></span> <button type="button" data-bk="undo-btn">Undo</button></span>
                <span class="flex-1"></span>
                <span class="bk-hint">empty rows are skipped</span>
                <a href="{{ route('expenses.index') }}" class="bk-btn" data-bk="cancel">Cancel</a>
                <button type="submit" class="bk-btn pri">Save all <kbd>Ctrl+Enter</kbd></button>
            </div>
        </form>
    </div>

    <template id="bulk-row-template">
        @include('finance.bulk_entry._row', ['index' => '__INDEX__', 'row' => ['type' => 'expense', 'date' => now()->toDateString()], 'rowType' => 'expense'] + $rowShared)
    </template>
</x-app-layout>
