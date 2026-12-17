<x-app-layout title="Personal Expenses">
    <div class="space-y-6">
        <x-money-tabs active="personal" />

        <!-- Page Header -->
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Personal Expenses</h1>
                <p class="text-xs text-slate-500">Track family, hotel, shopping, tour, and personal spending independently.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('statements.create', ['type' => 'personal']) }}" style="background-color: #db2777; color: #ffffff;" class="px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-sm transition flex items-center gap-1.5 cursor-pointer active:scale-95">
                    <span>📄</span> Take Statement
                </a>
                <a href="{{ route('personal-expenses.create') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-sm flex items-center gap-1.5 self-start transition active:scale-95 cursor-pointer">
                    <span>+</span> Add Personal Expense
                </a>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-3xl border border-pink-100 dark:border-pink-950/40 bg-white dark:bg-slate-900 p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Filtered Spend</span>
                    <span class="text-lg">🛍️</span>
                </div>
                <div class="mt-2 text-2xl font-bold text-pink-600">₹{{ number_format($totalAmount, 2) }}</div>
                <div class="mt-2 border-t border-slate-100 dark:border-slate-800 pt-2 text-[11px] text-slate-500">
                    {{ $expenses->total() }} recorded transaction(s)
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">This Month's Spend</span>
                    <span class="text-lg">📅</span>
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-900 dark:text-white">₹{{ number_format($monthAmount, 2) }}</div>
                <div class="mt-2 border-t border-slate-100 dark:border-slate-800 pt-2 text-[11px] text-slate-500">
                    Current calendar month
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Voluntary Spending</span>
                    <span class="text-lg">✨</span>
                </div>
                <div class="mt-2 text-2xl font-bold text-amber-500">₹{{ number_format($voluntaryAmount, 2) }}</div>
                <div class="mt-2 border-t border-slate-100 dark:border-slate-800 pt-2 text-[11px] text-slate-500">
                    Discretionary / Leisure
                </div>
            </div>
        </div>

        <!-- Active vs Archived Navigation Tabs -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-2">
            <div class="scroll-tabs [&>*]:shrink-0">
                <a href="{{ route('personal-expenses.index', array_merge(request()->except(['page', 'status']), ['status' => 'active'])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ ($status ?? 'active') === 'active' ? 'bg-pink-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>🛍️ Active Personal Expenses</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ ($status ?? 'active') === 'active' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">{{ $activeCount }}</span>
                </a>
                <a href="{{ route('personal-expenses.index', array_merge(request()->except(['page', 'status']), ['status' => 'archived'])) }}"
                   class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ ($status ?? 'active') === 'archived' ? 'bg-amber-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>📁 Archived / Historical</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ ($status ?? 'active') === 'archived' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">{{ $archivedCount }}</span>
                </a>
            </div>
            @if(($status ?? 'active') === 'archived')
                <div class="flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/40 px-3 py-1.5 rounded-xl border border-amber-200 dark:border-amber-900">
                    <span>ℹ️</span> <span>Historical Archive: Excluded from active statements. You can restore or delete items permanently.</span>
                </div>
            @endif
        </div>

        <!-- Filter Bar with Explicit Search & Reset -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 shadow-sm">
            <form action="{{ route('personal-expenses.index') }}" method="GET" class="space-y-3 text-xs">
                <input type="hidden" name="status" value="{{ $status ?? 'active' }}">
                <input type="hidden" name="period" value="custom">
                <div class="grid grid-cols-1 sm:grid-cols-3 md:grid-cols-6 gap-3">
                    <div>
                        <label class="block text-slate-400 mb-1">Category</label>
                        <select name="category_id" aria-label="Category" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Categories</option>
                            <x-category-options :categories="$categories" :selected="request('category_id')" />
                            <option value="none" @selected(request('category_id') === 'none')>No category</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-400 mb-1">Payment Method</label>
                        <select name="payment_method" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Methods</option>
                            @foreach($paymentMethods as $pm)
                                <option value="{{ $pm }}" {{ request('payment_method') == $pm ? 'selected' : '' }}>{{ $pm }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-400 mb-1">Done By</label>
                        <select name="done_by" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Payers</option>
                            <option value="Me" {{ request('done_by') == 'Me' ? 'selected' : '' }}>Me</option>
                            @foreach($familyMembers as $fm)
                                <option value="{{ $fm->name }}" {{ request('done_by') == $fm->name ? 'selected' : '' }}>{{ $fm->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-400 mb-1">Done To</label>
                        <select name="done_to" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                            <option value="">All Recipients</option>
                            <option value="Me" {{ request('done_to') == 'Me' ? 'selected' : '' }}>Me</option>
                            <option value="Family (all)" {{ request('done_to') == 'Family (all)' ? 'selected' : '' }}>Family (all)</option>
                            @foreach($familyMembers as $fm)
                                <option value="{{ $fm->name }}" {{ request('done_to') == $fm->name ? 'selected' : '' }}>{{ $fm->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-slate-400 mb-1">From Date</label>
                        <input type="date" name="from_date" value="{{ request('from_date') }}" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>

                    <div>
                        <label class="block text-slate-400 mb-1">To Date</label>
                        <input type="date" name="to_date" value="{{ request('to_date') }}" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <input type="search" name="search" value="{{ request('search') }}" maxlength="255" placeholder="Search a description" aria-label="Search a description" class="min-w-0 basis-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 sm:mr-auto sm:basis-72">
                    <a href="{{ route('personal-expenses.index', ['status' => $status ?? 'active']) }}" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-semibold transition">
                        🔄 Reset
                    </a>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-pink-600 hover:bg-pink-500 text-white font-bold transition shadow-sm cursor-pointer">
                        🔍 Search / Filter
                    </button>
                </div>
            </form>
        </div>

        <x-category-tabs :tabs="$tabs" route="personal-expenses.index" />

        <!-- Personal Expenses Table / Grouping Container -->
        <div class="rounded-3xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-clip">
            <x-bulk-bar type="personal" :status="$status ?? 'active'" :result-count="$expenses->total()" :result-total="$bulkTotal"
                :categories="$categories" :family-members="$familyMembers" :groups="$expenseGroups" />

            @if($expenses->isEmpty())
                <div class="text-center py-16 text-slate-400 text-xs">
                    <span class="text-3xl block mb-2">🛍️</span>
                    No personal expenses recorded for this filter.
                </div>
            @else
                <div class="sm:overflow-x-auto">
                    <table class="xr w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3.5 px-4"><input type="checkbox" class="bulk-check" data-bulk-all aria-label="Select every row on this page"></th>
                                <th class="py-3.5 px-4">Date</th>
                                <th class="py-3.5 px-4">Description</th>
                                <th class="py-3.5 px-4">Category</th>
                                <th class="py-3.5 px-4">Amount</th>
                                <th class="py-3.5 px-4">Method</th>
                                <th class="py-3.5 px-4">Done By / To</th>
                                <th class="py-3.5 px-4">Status</th>
                                <th class="py-3.5 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @php $shownGroupIds = []; @endphp
                            @foreach($expenses as $exp)
                                @php
                                    // The Archived tab lists every row by itself, so each can be restored.
                                    // A group on the Active tab shows only its active expenses.
                                    $isArchivedTab = ($status ?? 'active') === 'archived';
                                    $groupMembers = ! $isArchivedTab && $exp->personalExpenseGroup ? $exp->personalExpenseGroup->personalExpenses->reject(fn ($item) => $item->is_archived)->values() : collect();
                                    $isGroup = $groupMembers->count() > 1;
                                    if ($isGroup && in_array($exp->personalExpenseGroup->id, $shownGroupIds, true)) {
                                        continue;
                                    }
                                    $groupExpenses = $isGroup ? $groupMembers : collect([$exp]);
                                    if ($isGroup) {
                                        $shownGroupIds[] = $exp->personalExpenseGroup->id;
                                    }
                                    $displayExpense = $groupExpenses->first();
                                    $displayDate = $groupExpenses->sortByDesc('date')->first()->date;
                                    $displayAmount = $groupExpenses->sum(fn ($item) => $item->totalAmount());
                                    $displayMethods = $groupExpenses->pluck('payment_method')->unique()->implode(' + ');
                                @endphp
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">
                                    <td class="xr-check py-3 px-4">
                                        @if($isGroup)
                                            <div class="flex items-center gap-2 whitespace-nowrap">
                                                <input type="checkbox" class="bulk-check" data-bulk-group="{{ $exp->personalExpenseGroup->id }}" aria-label="Select every expense in {{ $exp->personalExpenseGroup->name }}">
                                                <button type="button" class="inline-flex h-6 w-6 items-center justify-center rounded-full border border-pink-200 bg-pink-50 text-sm font-bold leading-none text-pink-700 transition hover:bg-pink-100 cursor-pointer" aria-label="Show individual expenses" aria-expanded="false" onclick="togglePersonalExpenseGroup('{{ $exp->personalExpenseGroup->id }}', this)">›</button>
                                                <span class="hidden text-xs font-bold text-pink-700 sm:inline">{{ $groupExpenses->count() }} entries</span>
                                            </div>
                                        @else
                                            <input type="checkbox" class="bulk-check" data-bulk-row value="{{ $exp->id }}" data-amount="{{ $exp->totalAmount() }}" aria-label="Select {{ $exp->description ?: ($exp->category?->name ?? 'Personal Expense') }}">
                                        @endif
                                    </td>
                                    <td class="xr-date py-3 px-4 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                        {{ $displayDate->format('d M Y') }}
                                        @if($displayExpense->time)
                                            <span class="block text-[10px] text-slate-400">{{ $displayExpense->time }}</span>
                                        @endif
                                    </td>
                                    <td class="xr-desc py-3 px-4">
                                        <span class="font-semibold text-slate-900 dark:text-white block">
                                            {{ $isGroup ? $exp->personalExpenseGroup->name : ($exp->description ?: ($exp->category?->name ?? 'Personal Expense')) }}
                                            @if($isArchivedTab && $exp->trashed())
                                                <span class="ml-1 inline-flex items-center rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">Deleted</span>
                                            @endif
                                            @if(! $isGroup)
                                                <x-image-gallery-button class="ml-1" :urls="$exp->imageUrls()" :title="'Receipt: '.($exp->description ?: 'Personal Expense')" :subtitle="'₹'.number_format($exp->totalAmount(), 2).' · '.$exp->date?->format('d M Y')" />
                                            @endif
                                        </span>
                                        @if(!$isGroup && $exp->is_approximate)<x-approx-badge />@endif
                                        @if(!$isGroup && $exp->is_closed)
                                            <span class="mt-0.5 inline-flex items-center gap-1 rounded-full bg-slate-800 px-2 py-0.5 text-[10px] font-bold text-white">🔒 Settled{{ $exp->closed_reason === 'debt_closed' ? ' (debt closed)' : '' }}</span>
                                        @endif
                                        @if($isGroup)
                                            <span class="text-[11px] text-slate-400 block mt-0.5">{{ $groupExpenses->count() }} grouped transactions · {{ $displayMethods }}</span>
                                        @elseif($exp->notes)
                                            <span class="text-[11px] text-slate-400 italic block mt-0.5">{{ $exp->notes }}</span>
                                        @endif
                                    </td>
                                    <td class="xr-cat py-3 px-4 whitespace-nowrap">
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold bg-pink-50 dark:bg-pink-950/40 text-pink-700 dark:text-pink-300 border border-pink-200 dark:border-pink-900">
                                            {{ $displayExpense->category?->label ?? 'Personal' }}
                                        </span>
                                    </td>
                                    <td class="xr-amount py-3 px-4 font-bold text-pink-600 text-sm whitespace-nowrap">
                                        ₹{{ number_format($displayAmount, 2) }}
                                        @if(!$isGroup && (float) $exp->gst_amount > 0)
                                            <span class="block text-[10px] font-medium text-slate-500">Includes GST ₹{{ number_format($exp->gst_amount, 2) }}</span>
                                        @endif
                                        <x-money-back-note :records="$groupExpenses" />
                                    </td>
                                    <td class="xr-method py-3 px-4 text-slate-600 dark:text-slate-400 whitespace-nowrap font-medium">
                                        {{ $displayMethods ?: 'Cash' }}
                                    </td>
                                    <td class="xr-who py-3 px-4 whitespace-nowrap">
                                        @if($isGroup)
                                            <span class="text-slate-500 text-xs">Grouped</span>
                                        @else
                                            <span class="inline-flex items-center gap-1 font-semibold text-slate-700 dark:text-slate-300 text-xs">
                                                <span>{{ $exp->paidByLabel() }}</span>
                                                @if($exp->done_to)
                                                    <span class="text-slate-400 font-normal">→</span>
                                                    <span class="text-pink-600 dark:text-pink-400">{{ $exp->done_to }}</span>
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="xr-state py-3 px-4 whitespace-nowrap">
                                        @if(!$isGroup)
                                            @if($exp->expense_id)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                                    ✓ In Main Expenses
                                                </span>
                                            @else
                                                <div class="flex items-center gap-1.5">
                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                                        {{ $exp->adjusts_register ? 'Adjustment ₹'.number_format($exp->myPart(), 2) : 'Separate' }}
                                                    </span>
                                                </div>
                                            @endif
                                        @else
                                            <span class="text-slate-400 text-xs">Group</span>
                                        @endif
                                    </td>
                                    <td class="xr-act py-3 px-4 text-right whitespace-nowrap">
                                        @if($isGroup)
                                            <x-row-actions :title="$exp->personalExpenseGroup->name">
                                                <x-action-item onclick="togglePersonalExpenseGroup('{{ $exp->personalExpenseGroup->id }}', this)" note="Show or hide the entries">Details</x-action-item>
                                                <x-action-item onclick="openAddExpensesToPersonalGroupModal('{{ $exp->personalExpenseGroup->id }}', {{ Js::from($exp->personalExpenseGroup->name) }})">Add to group</x-action-item>
                                                <x-action-item onclick="openPersonalGroupNameModal('{{ $exp->personalExpenseGroup->id }}', {{ Js::from($exp->personalExpenseGroup->name) }})">Rename</x-action-item>
                                                @if(($status ?? 'active') === 'active')
                                                    <x-action-item :action="route('personal-expense-groups.destroy', $exp->personalExpenseGroup)" method="DELETE" danger :ask="[
                                                        'title' => 'Ungroup these expenses?', 'message' => 'They become separate rows again. No expense is deleted.', 'field' => 'confirmed',
                                                        'choices' => [['value' => '1', 'label' => 'Ungroup', 'detail' => $groupExpenses->count().' entries', 'tone' => 'neutral']],
                                                    ]">Ungroup</x-action-item>
                                                @endif
                                            </x-row-actions>
                                        @elseif(($status ?? 'active') === 'archived')
                                            <x-row-actions :title="$exp->description ?: 'Personal Expense'">
                                                <x-action-item :action="route('personal-expenses.restore', $exp)">Restore</x-action-item>
                                                <x-action-item danger onclick="openPersonalDeleteModal({{ $exp->id }}, {{ Js::from($exp->description ?: 'Personal Expense') }}, {{ $exp->totalAmount() }}, {{ Js::from($displayDate->format('d M Y')) }}, true)">Delete</x-action-item>
                                            </x-row-actions>
                                        @elseif($exp->is_approximate)
                                            <x-row-actions :title="$exp->description ?: 'Personal Expense'">
                                                <x-action-item :href="route('approximations.index')" note="Edit, delete or make it real">Open in Approximation</x-action-item>
                                            </x-row-actions>
                                        @else
                                            <x-row-actions :title="$exp->description ?: 'Personal Expense'">
                                                <x-action-item :action="route($exp->is_closed ? 'personal-expenses.reopen' : 'personal-expenses.close', $exp)">{{ $exp->is_closed ? 'Reopen' : 'Settle' }}</x-action-item>
                                                <x-action-item :href="route('personal-expenses.create', ['from' => $exp->id])" note="Opens the form filled in">Duplicate</x-action-item>
                                                <x-action-item :href="route('personal-expenses.edit', $exp)">Edit</x-action-item>
                                                @isset($recurringLinks[$exp->id])
                                                    <x-action-item :href="$recurringLinks[$exp->id]['url']" :note="$recurringLinks[$exp->id]['note']">{{ $recurringLinks[$exp->id]['label'] }}</x-action-item>
                                                @endisset
                                                <x-action-item :href="route('personal-expenses.show', $exp)" note="Change, refund, paid back">Money back</x-action-item>
                                                @unless($exp->expense_id)
                                                    <x-action-item :action="route('personal-expenses.convert-to-normal', $exp)" note="One linked entry in Expenses">Also record as normal expense</x-action-item>
                                                @endunless
                                                <x-action-item :action="route('personal-expenses.archive', $exp)" note="Keeps it, out of the totals">Archive</x-action-item>
                                                <x-action-item danger onclick="openPersonalDeleteModal({{ $exp->id }}, {{ Js::from($exp->description ?: 'Personal Expense') }}, {{ $exp->totalAmount() }}, {{ Js::from($displayDate->format('d M Y')) }}, false)">Delete</x-action-item>
                                            </x-row-actions>
                                        @endif
                                    </td>
                                </tr>
                                @if($isGroup)
                                    <tr id="personal-expense-group-details-{{ $exp->personalExpenseGroup->id }}" class="hidden">
                                        <td colspan="9" class="bg-slate-50/70 dark:bg-slate-800/30 p-0 border-y border-pink-100 dark:border-slate-700">
                                            <!-- Group Summary Strip -->
                                            <div class="grid grid-cols-2 gap-3 border-b border-pink-100 dark:border-slate-700 bg-pink-50/80 dark:bg-slate-800 p-4 text-xs sm:grid-cols-3">
                                                <div><span class="block text-slate-500">Group Total Spend</span><strong class="text-base text-pink-600 dark:text-pink-400">₹{{ number_format($displayAmount, 2) }}</strong></div>
                                                <div><span class="block text-slate-500">Payment Methods</span><strong class="text-slate-800 dark:text-slate-200">{{ $displayMethods }}</strong></div>
                                                <div><span class="block text-slate-500">Transaction Count</span><strong class="text-slate-800 dark:text-slate-200">{{ $groupExpenses->count() }} personal items</strong></div>
                                            </div>

                                            <!-- Nested Individual Entries Table -->
                                            <div class="p-3.5 space-y-2">
                                                <div class="flex items-center justify-between">
                                                    <span class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
                                                        <span>📋</span> Individual Entries in "{{ $exp->personalExpenseGroup->name }}" ({{ $groupExpenses->count() }})
                                                    </span>
                                                    <div class="flex items-center gap-2">
                                                        <button type="button" onclick="openAddExpensesToPersonalGroupModal('{{ $exp->personalExpenseGroup->id }}', @js($exp->personalExpenseGroup->name))" class="px-2.5 py-1 rounded-xl bg-pink-600 hover:bg-pink-500 text-white font-semibold text-[11px] shadow-xs cursor-pointer flex items-center gap-1">
                                                            <span>+</span> Add Expenses
                                                        </button>
                                                        
                                                    </div>
                                                </div>
                                                <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xs sm:overflow-x-auto">
                                                    <table class="xr w-full text-left text-xs">
                                                        <thead class="bg-slate-50 dark:bg-slate-800 text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-700">
                                                            <tr>
                                                                <th class="py-2.5 px-3"><span class="sr-only">Select</span></th>
                                                                <th class="py-2.5 px-3">Date</th>
                                                                <th class="py-2.5 px-3">Description</th>
                                                                <th class="py-2.5 px-3">Category</th>
                                                                <th class="py-2.5 px-3">Amount</th>
                                                                <th class="py-2.5 px-3">Method</th>
                                                                <th class="py-2.5 px-3">Done By / To</th>
                                                                <th class="py-2.5 px-3 text-right">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                            @foreach($groupExpenses as $child)
                                                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                                                                    <td class="xr-check py-2 px-3">
                                                                        <input type="checkbox" class="bulk-check" data-bulk-row data-group="{{ $exp->personalExpenseGroup->id }}" value="{{ $child->id }}" data-amount="{{ $child->totalAmount() }}" aria-label="Select {{ $child->description ?: 'this expense' }}">
                                                                    </td>
                                                                    <td class="xr-date py-2 px-3 font-mono text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                                                        {{ $child->date->format('d M Y') }}
                                                                        @if($child->time)<span class="block text-[10px] text-slate-400">{{ $child->time }}</span>@endif
                                                                    </td>
                                                                    <td class="xr-desc py-2 px-3 font-medium text-slate-900 dark:text-white">
                                                                        {{ $child->description ?: ($child->category?->name ?? 'Personal Expense') }}
                                                                        @if($child->notes)<span class="block text-[10px] text-slate-400">{{ $child->notes }}</span>@endif
                                                                    </td>
                                                                    <td class="xr-cat py-2 px-3 whitespace-nowrap">
                                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-pink-50 dark:bg-pink-950/40 text-pink-700 dark:text-pink-300 border border-pink-200 dark:border-pink-900">
                                                                            {{ $child->category?->label ?? 'Personal' }}
                                                                        </span>
                                                                    </td>
                                                                    <td class="xr-amount py-2 px-3 font-bold text-pink-600 dark:text-pink-400 whitespace-nowrap">
                                                                        ₹{{ number_format($child->totalAmount(), 2) }}
                                                                    </td>
                                                                    <td class="xr-method py-2 px-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                                                        {{ $child->payment_method ?: 'Cash' }}
                                                                    </td>
                                                                    <td class="xr-who py-2 px-3 whitespace-nowrap font-medium text-slate-700 dark:text-slate-300">
                                                                        <span>{{ $child->done_by ?: 'Me' }}</span>
                                                                        @if($child->done_to)
                                                                            <span class="text-slate-400 font-normal">→</span>
                                                                            <span class="text-pink-600 dark:text-pink-400">{{ $child->done_to }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="xr-act py-2 px-3 text-right whitespace-nowrap space-x-2">
                                                                        <x-row-actions :title="$child->description ?: 'Personal Expense'">
                                                                            <x-action-item :href="route('personal-expenses.create', ['from' => $child->id])" note="Opens the form filled in">Duplicate</x-action-item>
                                                                            <x-action-item :href="route('personal-expenses.edit', $child)">Edit</x-action-item>
                                                                            @isset($recurringLinks[$child->id])
                                                                                <x-action-item :href="$recurringLinks[$child->id]['url']" :note="$recurringLinks[$child->id]['note']">{{ $recurringLinks[$child->id]['label'] }}</x-action-item>
                                                                            @endisset
                                                                            <x-action-item :href="route('personal-expenses.show', $child)" note="Change, refund, paid back">Money back</x-action-item>
                                                                            <x-action-item :action="route('personal-expense-groups.expenses.detach', [$exp->personalExpenseGroup, $child])" method="DELETE" note="Becomes its own row">Take out of group</x-action-item>
                                                                            <x-action-item danger onclick="openPersonalDeleteModal({{ $child->id }}, {{ Js::from($child->description ?: 'Personal Expense') }}, {{ $child->totalAmount() }}, {{ Js::from($child->date->format('d M Y')) }}, {{ $child->is_archived ? 'true' : 'false' }})">Delete</x-action-item>
                                                                        </x-row-actions>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($expenses->hasPages())
                    <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                        {{ $expenses->links() }}
                    </div>
                @endif
            @endif
        </div>

        <!-- EDIT GROUP NAME MODAL -->
        <div id="personal-group-name-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4" onclick="if(event.target === this) closePersonalGroupNameModal()">
            <div class="w-full max-w-sm rounded-3xl bg-white dark:bg-slate-900 p-5 shadow-2xl border border-slate-200 dark:border-slate-800" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Edit group name</h2>
                    <button type="button" onclick="closePersonalGroupNameModal()" class="text-xl text-slate-400 hover:text-slate-600 cursor-pointer" aria-label="Close">&times;</button>
                </div>
                <form id="personal-group-name-form" action="" method="POST" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    <input id="personal-group-name-input" type="text" name="name" required maxlength="255" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-sm text-slate-900 dark:text-white">
                    <button type="submit" class="w-full rounded-xl bg-pink-600 py-2.5 text-sm font-semibold text-white hover:bg-pink-700 cursor-pointer">Save group name</button>
                </form>
            </div>
        </div>

        <!-- 3-BUTTON DELETE / ARCHIVE CONFIRMATION MODAL -->
        <div id="personal-expense-action-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4" onclick="if(event.target === this) closePersonalDeleteModal()">
            <div class="w-full max-w-md rounded-3xl bg-white dark:bg-slate-900 p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-2xl" id="personal-action-modal-icon">⚠️</span>
                        <h3 id="personal-action-modal-title" class="font-bold text-base text-slate-900 dark:text-white">Delete or Archive Personal Expense</h3>
                    </div>
                    <button type="button" onclick="closePersonalDeleteModal()" class="text-2xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">&times;</button>
                </div>

                <div class="p-3.5 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700/60 space-y-1.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400">Expense:</span>
                        <span id="personal-action-modal-desc" class="font-bold text-slate-900 dark:text-white truncate max-w-[220px]"></span>
                    </div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400">Amount & Date:</span>
                        <span class="font-bold text-pink-600 dark:text-pink-400"><span id="personal-action-modal-amount"></span> · <span id="personal-action-modal-date" class="text-slate-500 font-normal"></span></span>
                    </div>
                </div>

                <p id="personal-action-modal-help" class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                    Both move it to <strong>Archive/Historical</strong>, where it can be restored.
                </p>

                <!-- 3 Action Buttons -->
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-end gap-2.5">
                    <button type="button" onclick="closePersonalDeleteModal()" class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer transition">
                        Cancel
                    </button>

                    <!-- Archive Form -->
                    <form id="personal-action-archive-form" action="" method="POST" class="w-full sm:w-auto">
                        @csrf
                        <button type="submit" id="personal-action-archive-btn" class="w-full px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5">
                            <span>📁</span> <span>Archive</span>
                        </button>
                    </form>

                    <!-- Permanent Delete Form -->
                    <form id="personal-action-delete-form" action="" method="POST" class="w-full sm:w-auto">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5">
                            <span>🗑️</span> <span id="personal-action-delete-label">Delete</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ADD EXPENSES TO EXISTING PERSONAL GROUP MODAL (PULLS ACROSS ALL PAGES) -->
        <div id="add-to-personal-group-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4" onclick="if(event.target === this) closeAddExpensesToPersonalGroupModal()">
            <div class="w-full max-w-lg rounded-3xl bg-white dark:bg-slate-900 p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4 max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="font-bold text-base text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span>➕</span> Add Personal Expenses to Group
                        </h3>
                        <p id="add-to-personal-group-sub" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
                    </div>
                    <button type="button" onclick="closeAddExpensesToPersonalGroupModal()" class="text-2xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">&times;</button>
                </div>

                <!-- Instant Search across all pages -->
                <div class="relative">
                    <input type="text" id="add-personal-group-search-input" oninput="debounceFetchPersonalGroupExpenses()" placeholder="Search unassigned personal expenses across all pages by name, date, category, amount..." class="w-full text-xs px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-pink-500">
                </div>

                <!-- Form submitting to personal-expense-groups.expenses.attach -->
                <form id="add-to-personal-group-form" action="" method="POST" class="flex-1 overflow-hidden flex flex-col space-y-3">
                    @csrf
                    <div id="add-personal-group-items-list" class="flex-1 overflow-y-auto space-y-2 pr-1 min-h-[220px] max-h-[360px]">
                        <div class="py-10 text-center text-slate-400 text-xs">Loading available unassigned personal expenses...</div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                        <span id="add-personal-group-selected-count" class="text-xs font-semibold text-slate-500">0 selected</span>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="closeAddExpensesToPersonalGroupModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer">Cancel</button>
                            <button type="submit" id="add-personal-group-submit-btn" disabled class="px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 disabled:opacity-50 text-white font-semibold text-xs transition cursor-pointer">Add to Group</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <script>
        function togglePersonalExpenseGroup(groupId, button) {
            const details = document.getElementById(`personal-expense-group-details-${groupId}`);
            if (!details) return;
            const isHidden = details.classList.toggle('hidden');
            const toggleButton = button.matches('button[aria-label]') ? button : button.closest('tr')?.querySelector('button[aria-label]');
            if (toggleButton) toggleButton.textContent = isHidden ? '›' : '⌄';
            button.setAttribute('aria-expanded', String(!isHidden));
        }

        function openPersonalGroupNameModal(groupId, groupName) {
            document.getElementById('personal-group-name-form').action = `/finance/personal-expense-groups/${groupId}`;
            document.getElementById('personal-group-name-input').value = groupName;
            const modal = document.getElementById('personal-group-name-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('personal-group-name-input').focus();
        }

        function closePersonalGroupNameModal() {
            const modal = document.getElementById('personal-group-name-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openPersonalDeleteModal(id, description, amount, date, isArchived) {
            document.getElementById('personal-action-modal-desc').textContent = description || 'Personal Expense';
            document.getElementById('personal-action-modal-amount').textContent = '₹' + Number(amount).toFixed(2);
            document.getElementById('personal-action-modal-date').textContent = date;
            
            const archiveBtn = document.getElementById('personal-action-archive-btn');
            const archiveForm = document.getElementById('personal-action-archive-form');
            const deleteForm = document.getElementById('personal-action-delete-form');
            const helpText = document.getElementById('personal-action-modal-help');
            const modalTitle = document.getElementById('personal-action-modal-title');
            
            deleteForm.action = `/finance/personal-expenses/${id}`;
            document.getElementById('personal-action-delete-label').textContent = isArchived ? 'Delete permanently' : 'Delete';

            if (isArchived) {
                modalTitle.textContent = 'Permanently Delete Personal Expense?';
                archiveForm.action = `/finance/personal-expenses/${id}/restore`;
                archiveBtn.innerHTML = '<span>↩</span> <span>Restore to Active</span>';
                archiveBtn.className = 'w-full px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5';
                helpText.innerHTML = 'This expense is currently in <strong>Archived/Historical</strong>. You can restore it to active tracking or permanently delete it from the database.';
            } else {
                modalTitle.textContent = 'Delete or Archive Personal Expense';
                archiveForm.action = `/finance/personal-expenses/${id}/archive`;
                archiveBtn.innerHTML = '<span>📁</span> <span>Archive</span>';
                archiveBtn.className = 'w-full px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-sm transition cursor-pointer flex items-center justify-center gap-1.5';
                helpText.innerHTML = '<strong>Archive</strong> keeps it out of the totals. <strong>Delete</strong> also removes its copy in Expenses, if it has one. Both can be restored from Archived/Historical.';
            }
            
            const modal = document.getElementById('personal-expense-action-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closePersonalDeleteModal() {
            const modal = document.getElementById('personal-expense-action-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        let currentActivePersonalGroupId = null;
        let personalGroupFetchTimeout = null;

        function openAddExpensesToPersonalGroupModal(groupId, groupName) {
            currentActivePersonalGroupId = groupId;
            document.getElementById('add-to-personal-group-sub').textContent = 'Target Group: ' + groupName;
            document.getElementById('add-to-personal-group-form').action = '/finance/personal-expense-groups/' + groupId + '/expenses/attach';
            document.getElementById('add-personal-group-search-input').value = '';
            document.getElementById('add-to-personal-group-modal').classList.remove('hidden');
            document.getElementById('add-to-personal-group-modal').classList.add('flex');
            fetchUnassignedPersonalGroupExpenses('');
        }

        function closeAddExpensesToPersonalGroupModal() {
            document.getElementById('add-to-personal-group-modal').classList.add('hidden');
            document.getElementById('add-to-personal-group-modal').classList.remove('flex');
        }

        function debounceFetchPersonalGroupExpenses() {
            clearTimeout(personalGroupFetchTimeout);
            personalGroupFetchTimeout = setTimeout(() => {
                const q = document.getElementById('add-personal-group-search-input').value;
                fetchUnassignedPersonalGroupExpenses(q);
            }, 250);
        }

        function fetchUnassignedPersonalGroupExpenses(query) {
            const list = document.getElementById('add-personal-group-items-list');
            list.innerHTML = '<div class="py-10 text-center text-slate-400 text-xs">Searching unassigned personal expenses...</div>';
            updatePersonalGroupSubmitState();

            fetch('{{ route('personal-expense-groups.unassigned') }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(items => {
                if (!items || items.length === 0) {
                    list.innerHTML = '<div class="py-10 text-center text-slate-400 text-xs">No unassigned personal expenses found matching search.</div>';
                    return;
                }
                list.innerHTML = items.map(item => `
                    <label class="flex items-center justify-between p-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 hover:bg-pink-50/60 dark:hover:bg-slate-800 cursor-pointer transition">
                        <div class="flex items-center gap-3">
                            <input type="checkbox" name="expense_ids[]" value="${item.id}" onchange="updatePersonalGroupSubmitState()" class="rounded border-slate-300 text-pink-600 focus:ring-pink-500">
                            <div>
                                <span class="font-bold text-xs text-slate-900 dark:text-white block">${item.description}</span>
                                <div class="flex items-center gap-2 text-[10px] text-slate-500 mt-0.5">
                                    <span>${item.date}</span>
                                    <span>&bull;</span>
                                    <span>${item.category}</span>
                                    <span>&bull;</span>
                                    <span class="font-semibold text-pink-700">${item.done_by}${item.done_to ? ' &rarr; ' + item.done_to : ''}</span>
                                </div>
                            </div>
                        </div>
                        <span class="font-extrabold text-sm text-pink-600 dark:text-pink-400">₹${item.amount}</span>
                    </label>
                `).join('');
                updatePersonalGroupSubmitState();
            })
            .catch(err => {
                list.innerHTML = '<div class="py-8 text-center text-rose-500 text-xs">Failed to load personal expenses. Please try again.</div>';
            });
        }

        function updatePersonalGroupSubmitState() {
            const checked = document.querySelectorAll('#add-personal-group-items-list input[type="checkbox"]:checked');
            const count = checked.length;
            const btn = document.getElementById('add-personal-group-submit-btn');
            const label = document.getElementById('add-personal-group-selected-count');
            if (btn) btn.disabled = count === 0;
            if (label) label.textContent = count + ' selected';
        }
    </script>
</x-app-layout>
