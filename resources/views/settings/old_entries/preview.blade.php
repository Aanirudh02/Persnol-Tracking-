<x-app-layout title="Fix old entries: preview">
    <div class="mx-auto max-w-2xl space-y-6 text-xs">
        <div>
            <a href="{{ route('old-entries.index') }}" class="font-semibold text-slate-500 hover:text-indigo-600">&larr; Fix old entries</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900 dark:text-white">Before → after</h1>
            <p class="mt-1 text-slate-500">{{ $modeLabels[$preview['mode']] }}. Nothing has changed yet.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2 dark:border-slate-800 dark:bg-slate-900">
            @foreach($preview['lines'] as $line)
                <p class="text-sm text-slate-800 dark:text-slate-200">• {{ $line }}</p>
            @endforeach
            <p class="text-slate-500">Income totals go down by ₹{{ number_format(abs($preview['income_total_change']), 2) }} and expense totals by ₹{{ number_format(abs($preview['expense_total_change']), 2) }}, because this money was neither earned nor spent.</p>
        </div>

        <div class="rounded-2xl border p-4 shadow-sm {{ $preview['closing_unchanged'] ? 'border-emerald-200 bg-emerald-50' : 'border-rose-200 bg-rose-50' }}">
            <h2 class="mb-2 font-bold {{ $preview['closing_unchanged'] ? 'text-emerald-900' : 'text-rose-900' }}">
                {{ $preview['closing_unchanged'] ? '✓ Cash register closing stays the same' : 'The cash register closing would change, so this cannot be converted' }}
            </h2>
            <table class="w-full">
                <thead class="text-left text-slate-500"><tr><th class="py-1">Register</th><th class="py-1 text-right">Before</th><th class="py-1 text-right">After</th></tr></thead>
                <tbody>
                    @foreach($preview['before'] as $label => $before)
                        <tr class="border-t border-black/5">
                            <td class="py-1">{{ $label }}</td>
                            <td class="py-1 text-right font-semibold">₹{{ number_format($before, 2) }}</td>
                            <td class="py-1 text-right font-semibold">₹{{ number_format($preview['after'][$label] ?? 0, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($preview['closing_unchanged'])
            <form method="POST" action="{{ route('old-entries.convert') }}" class="flex items-center gap-3">
                @csrf
                <input type="hidden" name="mode" value="{{ $preview['mode'] }}">
                <input type="hidden" name="income_id" value="{{ $preview['income']->id }}">
                <input type="hidden" name="expense_id" value="{{ $preview['expense']->id }}">
                <button class="rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-teal-700">Convert</button>
                <a href="{{ route('old-entries.index') }}" class="font-semibold text-slate-500 hover:underline">Cancel</a>
                <span class="text-slate-400">Backed up; you can undo it on the previous page.</span>
            </form>
        @endif
    </div>
</x-app-layout>
