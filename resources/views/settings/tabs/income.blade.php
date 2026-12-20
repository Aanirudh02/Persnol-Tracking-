@if($canChangeForAll)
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
@endif

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-lg font-semibold text-slate-900">Money received sources</h2>
        <p class="text-sm text-slate-500 mt-1">Made from your income. A source you type in the income form comes here by itself. Press one to see its income.</p>
    </div>
    <div class="p-6 space-y-4 text-sm">
        <form action="{{ route('options.store') }}" method="POST" class="flex gap-2">
            @csrf
            <input type="hidden" name="type" value="income_source">
            <div class="min-w-0 flex-1"><input type="text" name="name" required maxlength="100" placeholder="New source, e.g. Cashback" aria-label="New source" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 py-2"></div>
            <button type="submit" class="min-h-11 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white hover:bg-slate-800">+ Add</button>
        </form>
        <ul class="divide-y divide-slate-100">
            @forelse($incomeSources as $source)
                <li class="flex min-h-12 items-center justify-between gap-3 py-2">
                    <div class="min-w-0 [overflow-wrap:anywhere]">
                        @if($source['count'] > 0)
                            <a href="{{ route('income.index', ['by' => 'source', 'tab' => $source['key']]) }}" class="font-semibold text-slate-900 hover:underline">{{ $source['name'] }}</a>
                            <span class="block text-xs text-slate-500">{{ $source['count'] }} {{ Str::plural('entry', $source['count']) }} · last {{ $source['last']->format('d M Y') }}</span>
                        @else
                            <span class="font-semibold text-slate-700">{{ $source['name'] }}</span>
                            <span class="block text-xs text-slate-500">Not used yet</span>
                        @endif
                    </div>
                    @if($source['count'] > 0)
                        <b class="shrink-0 tabular-nums text-emerald-700">₹{{ number_format($source['total'], 2) }}</b>
                    @elseif($source['option_id'])
                        <form action="{{ route('options.destroy', $source['option_id']) }}" method="POST" class="shrink-0">@csrf @method('DELETE')
                            <button type="submit" class="min-h-9 rounded-lg px-2 text-xs font-semibold text-rose-700 hover:underline" aria-label="Remove {{ $source['name'] }}">Remove</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="py-2 text-xs text-slate-500">No sources yet.</li>
            @endforelse
        </ul>
    </div>
</div>

{{-- Income goes by its source. An old category shows only while it is archived and has income, which is left out of the totals --}}
@if($archivedIncomeCategories->isNotEmpty())
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-lg font-semibold text-slate-900">Old income categories</h2>
        <p class="text-sm text-slate-500 mt-1">Income has only a source now. Income in an archived category is left out of the totals; unarchive it to count it again.</p>
    </div>
    <div class="p-6 text-sm">
        @foreach($archivedIncomeCategories as $cat)
            <div class="flex items-center justify-between py-1.5 border-b border-slate-50">
                <span>{{ $cat->name }}</span>
                @if(($cat->user_id && (int) $cat->user_id === auth()->id()) || auth()->user()->isAdmin())
                    <form action="{{ route('categories.archive', ['type' => 'income', 'id' => $cat->id]) }}" method="POST">@csrf
                        <button class="text-xs font-semibold text-slate-600 hover:underline">Unarchive</button>
                    </form>
                @else
                    <span class="text-xs text-slate-400">Shared</span>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif
