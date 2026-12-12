@php
    $usedClassifications = array_unique(array_merge(
        \App\Models\Expense::whereNotNull('classification')->pluck('classification')->unique()->toArray(),
        \App\Models\PersonalExpense::whereNotNull('classification')->pluck('classification')->unique()->toArray(),
    ));
@endphp

<div class="rounded-2xl border border-violet-200 dark:border-violet-900/40 bg-violet-50 dark:bg-violet-950/30 p-5 shadow-sm">
    <div class="mb-4">
        <h2 class="text-lg font-semibold text-violet-950 dark:text-violet-100">Expense classification types</h2>
        <p class="mt-0.5 text-xs text-violet-700 dark:text-violet-300">Tags used to classify normal and personal expenses. Used on the <a href="{{ route('classification.index') }}" class="underline font-semibold">Classifications page</a>. A tag that is in use cannot be deleted until it is cleared from those expenses.</p>
    </div>

    <form action="{{ route('options.store') }}" method="POST" class="flex gap-2 mb-4">
        @csrf
        <input type="hidden" name="type" value="expense_classification">
        <input type="text" name="name" placeholder="New tag name (e.g. Fixed, Variable)…" required maxlength="100"
               class="flex-1 px-3 py-2 text-sm border border-violet-200 dark:border-violet-700 dark:bg-slate-800 dark:text-slate-100 rounded-xl focus:ring-2 focus:ring-violet-400 focus:outline-none">
        <button type="submit" class="px-4 py-2 bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold rounded-xl transition active:scale-95">+ Add</button>
    </form>

    <div class="space-y-2">
        @forelse($expenseClassifications as $cls)
            @php $isUsed = in_array($cls['name'], $usedClassifications, true) @endphp
            <div class="flex flex-wrap items-center gap-2 bg-white dark:bg-slate-800 border border-violet-100 dark:border-violet-900/30 rounded-xl px-3 py-2.5">
                <span class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $cls['color'] ?? '#6b7280' }}"></span>
                @if(! empty($cls['is_system']))
                    <span class="flex-1 text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $cls['icon'] ?? '' }} {{ $cls['name'] }} <span class="ml-1 text-[10px] font-normal text-slate-400">System</span></span>
                @else
                    <form action="{{ route('options.update', $cls['id']) }}" method="POST" class="flex-1 flex gap-1 min-w-[160px]">
                        @csrf
                        @method('PUT')
                        <input type="text" name="name" value="{{ $cls['name'] }}" required maxlength="100" aria-label="Rename {{ $cls['name'] }}"
                               class="flex-1 min-w-0 px-2 py-1 text-sm font-semibold border border-transparent hover:border-violet-200 focus:border-violet-300 dark:bg-slate-800 dark:text-slate-100 rounded-lg focus:ring-1 focus:ring-violet-400 focus:outline-none">
                        <button type="submit" class="px-2 py-1 bg-violet-600 text-white text-xs font-bold rounded-lg hover:bg-violet-700 transition">Rename</button>
                    </form>
                @endif
                @if($isUsed)
                    <span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 rounded-full">In use</span>
                @endif
                @if(empty($cls['is_system']))
                    @if($isUsed)
                        <span title="In use on expenses: clear the classification from those expenses first" class="px-2 py-1 text-[11px] font-semibold text-slate-300 cursor-not-allowed select-none">🗑️ Delete</span>
                    @else
                        <form action="{{ route('options.destroy', $cls['id']) }}" method="POST" onsubmit="return confirm(@js('Delete classification \''.$cls['name'].'\'?'));">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2 py-1 text-[11px] font-semibold text-rose-500 hover:text-rose-700 transition">🗑️ Delete</button>
                        </form>
                    @endif
                @endif
            </div>
        @empty
            <p class="text-xs text-violet-400 italic">No classification types yet. Add one above; defaults are seeded on the next visit to Classifications.</p>
        @endforelse
    </div>
</div>
