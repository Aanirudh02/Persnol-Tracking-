{{-- Income close-out (UI redesign part 4): Open → Closed (Kept / Unaccounted) → Reopen --}}
@php
    $isClosed = $closeState['state'] === 'closed';
    $isAuto = $closeState['is_auto'];
    $left = $closeState['left'];
    $canClose = $closeState['state'] === 'open' || ($isClosed && $isAuto);
    $wallet = $income->payment_method === 'Cash' ? 'wallet' : $income->payment_method;
    $oldOutcome = old('outcome', $isAuto ? 'unaccounted' : 'kept');
    $oldAdjustment = old('adjustment', 'none');
@endphp
<div id="close-out" class="rounded-3xl border bg-white p-6 shadow-sm space-y-4 {{ $isClosed ? ($closeState['outcome'] === 'kept' ? 'border-emerald-200' : 'border-rose-200') : 'border-slate-200' }}">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h3 class="text-base font-bold text-slate-900">Close-out</h3>
            @if($closeState['state'] === 'tallied')
                <p class="text-xs text-slate-500">Fully tallied: nothing is left to close.</p>
            @elseif($isClosed)
                <p class="text-xs font-semibold {{ $closeState['outcome'] === 'kept' ? 'text-emerald-700' : 'text-rose-700' }}">
                    Closed · {{ $closeState['outcome'] === 'kept' ? 'Kept' : 'Unaccounted' }}
                    @if($isAuto)
                        (auto, {{ $closePeriodDays }} days, on {{ $closeState['closes_on']->format('d M Y') }})
                    @elseif($income->closed_at)
                        on {{ $income->closed_at->format('d M Y') }}
                    @endif
                    · left ₹{{ number_format($left, 2) }}
                </p>
                @if($income->close_note)
                    <p class="text-xs text-slate-600">“{{ $income->close_note }}”</p>
                @endif
                @if($income->close_adjustment_date)
                    <p class="text-xs text-slate-600">
                        @if($income->close_adjustment_amount !== null)
                            Added a register adjustment of ₹{{ number_format((float) $income->close_adjustment_amount, 2) }} ({{ $income->payment_method }}) on <a href="{{ route('daily-balances.index', ['date' => $income->close_adjustment_date->toDateString()]) }}" class="font-semibold text-indigo-600 hover:underline">{{ $income->close_adjustment_date->format('d M Y') }}</a>. Reopening removes it.
                        @else
                            Linked to the register adjustment on <a href="{{ route('daily-balances.index', ['date' => $income->close_adjustment_date->toDateString()]) }}" class="font-semibold text-indigo-600 hover:underline">{{ $income->close_adjustment_date->format('d M Y') }}</a>.
                        @endif
                    </p>
                @endif
            @else
                <p class="text-xs text-slate-500">
                    ₹{{ number_format($left, 2) }} not matched to expenses.
                    @if($closeState['closes_on'])
                        Closes by itself as "Unaccounted" on {{ $closeState['closes_on']->format('d M Y') }} ({{ $closeState['days_left'] }} {{ Str::plural('day', $closeState['days_left']) }}).
                    @elseif($income->reopened_at)
                        Reopened on {{ $income->reopened_at->format('d M Y') }}: it will not close by itself again.
                    @elseif($income->tally_mode === 'separate')
                        Standalone: it does not close by itself.
                    @endif
                </p>
            @endif
        </div>
        @if($isClosed)
            <form action="{{ route('income.reopen', $income) }}" method="POST" @if($income->close_adjustment_amount !== null) onsubmit="return confirm('Reopen this income? The register adjustment of ₹{{ number_format((float) $income->close_adjustment_amount, 2) }} it added on {{ $income->close_adjustment_date?->format('d M Y') }} will be removed.');" @endif>
                @csrf
                <button type="submit" class="rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-700">Reopen to tally</button>
            </form>
        @endif
    </div>

    @if($canClose)
        <details class="group" @if($errors->hasAny(['outcome', 'adjustment', 'adjustment_date', 'note']) || ! $isClosed) open @endif>
            <summary class="cursor-pointer text-xs font-semibold text-indigo-700">{{ $isClosed ? 'Mark it Kept, or link / add a register adjustment' : 'Close this income' }}</summary>
            <form action="{{ route('income.close', $income) }}" method="POST" class="mt-3 space-y-3 text-xs" data-close-out-form>
                @csrf
                @if($errors->hasAny(['outcome', 'adjustment', 'adjustment_date', 'note']))
                    <p class="font-semibold text-rose-600">{{ $errors->first('outcome') ?: ($errors->first('adjustment') ?: ($errors->first('adjustment_date') ?: $errors->first('note'))) }}</p>
                @endif
                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 p-3 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50/40">
                    <input type="radio" name="outcome" value="kept" class="mt-0.5" @checked($oldOutcome === 'kept')>
                    <span><b class="block text-slate-900">Kept: it's still with me</b><span class="text-slate-500">Still in your {{ $wallet }}. The register already counts it; nothing changes there.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 p-3 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50/40">
                    <input type="radio" name="outcome" value="unaccounted" class="mt-0.5" @checked($oldOutcome === 'unaccounted')>
                    <span><b class="block text-slate-900">Unaccounted: spent, not recorded</b><span class="text-slate-500">Mark it as gone. Optionally link it to a register adjustment that already explains it, or add one.</span></span>
                </label>

                <fieldset data-adjustment-box class="space-y-2 rounded-xl border border-dashed border-slate-300 p-3" @if($oldOutcome !== 'unaccounted') hidden @endif>
                    <legend class="px-1 font-semibold text-slate-700">Register ({{ $income->payment_method }})</legend>
                    <label class="flex items-start gap-2"><input type="radio" name="adjustment" value="none" class="mt-0.5" @checked($oldAdjustment === 'none')><span><b>Don't change the register</b> <span class="text-slate-500">Just record it as unaccounted.</span></span></label>
                    @foreach($linkableAdjustments as $adj)
                        <label class="flex items-start gap-2">
                            <input type="radio" name="adjustment" value="link" data-adjustment-date="{{ $adj['date'] }}" class="mt-0.5" @checked($oldAdjustment === 'link' && old('adjustment_date') === $adj['date'])>
                            <span><b>Link to {{ \Carbon\Carbon::parse($adj['date'])->format('d M Y') }} · ₹{{ number_format($adj['amount'], 2) }}</b>@if($adj['note']) <span class="text-slate-500">“{{ $adj['note'] }}”</span>@endif <span class="text-slate-400">(no change)</span></span>
                        </label>
                    @endforeach
                    @if($registerTracksMethod)
                        <label class="flex items-start gap-2">
                            <input type="radio" name="adjustment" value="add" class="mt-0.5" @checked($oldAdjustment === 'add')>
                            <span>
                                <b>Add an adjustment of −₹{{ number_format($left, 2) }}</b>
                                <span class="text-slate-500">Only if your {{ $income->payment_method }} count is really short. This lowers that day's closing and every day after it.</span>
                                <span class="mt-1 flex items-center gap-2">
                                    <span class="text-slate-600">On</span>
                                    <input type="date" data-add-date value="{{ old('adjustment', 'none') === 'add' ? old('adjustment_date', now()->toDateString()) : now()->toDateString() }}" min="{{ $earliestAdjustmentDate }}" max="{{ now()->toDateString() }}" class="rounded-lg border border-slate-300 px-2 py-1">
                                </span>
                            </span>
                        </label>
                    @else
                        <p class="text-slate-500">The Daily Cash Register does not track {{ $income->payment_method }}, so no adjustment can be added.</p>
                    @endif
                    <input type="hidden" name="adjustment_date" value="{{ old('adjustment_date') }}" data-adjustment-date-input>
                </fieldset>

                <div>
                    <label class="mb-1 block font-semibold text-slate-700" for="close-note">Note (optional)</label>
                    <input id="close-note" type="text" name="note" maxlength="255" value="{{ old('note') }}" placeholder="e.g. spent on small snacks, not logged" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="this.closest('details').open = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="rounded-xl bg-slate-900 px-5 py-2 font-bold text-white hover:bg-slate-800">Close income</button>
                </div>
            </form>
        </details>
        <script>
            (() => {
                const form = document.querySelector('[data-close-out-form]');
                if (!form) { return; }
                const box = form.querySelector('[data-adjustment-box]');
                const dateInput = form.querySelector('[data-adjustment-date-input]');
                form.querySelectorAll('input[name="outcome"]').forEach((radio) => radio.addEventListener('change', () => {
                    box.hidden = form.querySelector('input[name="outcome"]:checked')?.value !== 'unaccounted';
                }));
                form.addEventListener('submit', () => {
                    const outcome = form.querySelector('input[name="outcome"]:checked')?.value;
                    const choice = form.querySelector('input[name="adjustment"]:checked');
                    if (outcome !== 'unaccounted' || !choice) {
                        form.querySelectorAll('input[name="adjustment"]').forEach((radio) => { radio.disabled = true; });
                        dateInput.value = '';
                        return;
                    }
                    dateInput.value = choice.value === 'link' ? choice.dataset.adjustmentDate
                        : (choice.value === 'add' ? (form.querySelector('[data-add-date]')?.value || '') : '');
                });
            })();
        </script>
    @endif
</div>
