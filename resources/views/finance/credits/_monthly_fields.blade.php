{{-- A part paid every month; it then shows in Coming up. $item: the credit or debt, or null on Add --}}
<div>
    <label class="font-semibold text-slate-700" for="monthly_amount">Paid each month (₹) <span class="font-normal text-slate-400">optional</span></label>
    <input type="number" step="0.01" min="0.01" name="monthly_amount" id="monthly_amount" value="{{ old('monthly_amount', $item?->monthly_amount) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
</div>
<div>
    <label class="font-semibold text-slate-700" for="monthly_day">On day <span class="font-normal text-slate-400">1 to 31</span></label>
    <input type="number" step="1" min="1" max="31" name="monthly_day" id="monthly_day" value="{{ old('monthly_day', $item?->monthly_day) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
</div>
