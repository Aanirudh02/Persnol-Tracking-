<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Close-out of income</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Income with money not matched to expenses closes by itself as "Unaccounted" once this period has passed. Reopen it any time to tally more.</p>
    </div>
    <form action="{{ route('settings.income-close-out') }}" method="POST" class="p-6 space-y-4 text-sm">
        @csrf
        <div class="max-w-xs">
            <label for="income_close_after_days" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Close income after</label>
            <select id="income_close_after_days" name="income_close_after_days" class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-sm">
                @foreach([0 => 'Off', 30 => '30 days (1 month)', 60 => '60 days (2 months)', 90 => '90 days (3 months)'] as $days => $label)
                    <option value="{{ $days }}" @selected(($incomeCloseAfterDays ?? 0) === $days)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Counted from the income's date. Standalone incomes and incomes you reopened never close by themselves. Turning this Off opens them again.</p>
        </div>
        <p class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 px-3 py-2.5 text-xs text-slate-600 dark:text-slate-300">Closing never changes the Daily Cash Register. Only when you close one as "Unaccounted" and choose "add an adjustment" does the register change.</p>
        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">Save</button>
    </form>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-lg font-semibold text-slate-900">Money received categories</h2>
        <p class="text-sm text-slate-500 mt-1">Archived categories stay assignable but are excluded from totals.</p>
    </div>
    <div class="p-6 text-sm">
        @forelse($incomeCategories ?? [] as $cat)
            <div class="flex items-center justify-between py-1.5 border-b border-slate-50">
                <span>{{ $cat->name }} @if($cat->is_archived)<span class="text-xs text-slate-400">Archived</span>@endif</span>
                @if(($cat->user_id && (int) $cat->user_id === auth()->id()) || auth()->user()->isAdmin())
                    <form action="{{ route('categories.archive', ['type' => 'income', 'id' => $cat->id]) }}" method="POST">@csrf
                        <button class="text-xs font-semibold text-slate-600 hover:underline">{{ $cat->is_archived ? 'Unarchive' : 'Archive' }}</button>
                    </form>
                @else
                    <span class="text-xs text-slate-400">Shared</span>
                @endif
            </div>
        @empty
            <p class="text-xs text-slate-400 italic">No categories yet.</p>
        @endforelse
    </div>
</div>
