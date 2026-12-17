<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-lg font-semibold text-slate-900 dark:text-white">My choices</h2>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Only for you. Other people who log in have their own.</p>
    </div>
    <form action="{{ route('settings.choices') }}" method="POST" class="p-6 space-y-4 text-sm">
        @csrf
        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-semibold text-slate-800">My part of a personal expense</legend>
            <p class="text-xs text-slate-500">What happens with the money you paid yourself when you save a personal expense.</p>
            @foreach(App\Models\UserSetting::MY_PART_CHOICES as $value => $label)
                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 hover:bg-slate-50">
                    <input type="radio" name="my_part" value="{{ $value }}" @checked($myPart === $value) class="h-4 w-4 accent-slate-900">
                    <span class="font-medium text-slate-800">{{ $label }}</span>
                </label>
            @endforeach
        </fieldset>
        <fieldset class="space-y-2 pt-2">
            <legend class="mb-1 text-sm font-semibold text-slate-800">My limits for normal expenses</legend>
            <p class="text-xs text-slate-500">You see what is left when you add an expense and in the Finance Hub. Going over is only a warning. Empty means no limit.</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach(['month' => 'A month', 'week' => 'A week (from Monday)', 'day' => 'A day'] as $period => $label)
                    <label><span class="mb-1 block text-xs font-semibold text-slate-600">{{ $label }}</span>
                        <input type="number" name="limits[{{ $period }}]" min="1" max="9999999999" step="0.01" inputmode="decimal" value="{{ $myLimits[$period] ?? '' }}" placeholder="No limit" class="min-h-11 w-full rounded-xl border border-slate-300 px-3 py-2">
                    </label>
                @endforeach
            </div>
        </fieldset>
        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">Save</button>
    </form>
</div>
