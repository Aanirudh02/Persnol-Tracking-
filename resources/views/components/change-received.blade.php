@props([
    'methods' => [],
    'amount' => null,
    'method' => null,
    'idPrefix' => null,
])

{{-- Phase 2.5b: change handed back on this payment. The amount above stays the real cost. --}}
<details @if($idPrefix) id="{{ $idPrefix }}-change-box" @endif class="rounded-xl border border-teal-200 bg-teal-50/50 px-3 py-2 text-xs sm:col-span-2" @if(filled($amount) && (float) $amount > 0) open @endif>
    <summary class="cursor-pointer font-semibold text-teal-800">↩ Change received (optional)</summary>
    <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2">
        <label class="block">
            <span class="mb-1 block font-semibold text-slate-700">Change you got back</span>
            <input type="number" step="0.01" min="0" name="change_received" @if($idPrefix) id="{{ $idPrefix }}-change-input" @endif value="{{ $amount }}" placeholder="0.00" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
        </label>
        <label class="block">
            <span class="mb-1 block font-semibold text-slate-700">Came back by</span>
            <select name="change_method" @if($idPrefix) id="{{ $idPrefix }}-change-method-input" @endif class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                <option value="">Same way I paid</option>
                @foreach(collect($methods)->reject(fn ($item) => strtolower($item) === 'split') as $item)
                    <option value="{{ $item }}" @selected($method === $item)>{{ $item }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <p class="mt-2 text-[11px] text-slate-500">Enter the real cost as the amount. Example: cost ₹250, you gave ₹300 cash and got ₹50 back: amount 250, change 50. You gave = amount + change. Not an income.</p>
</details>
