{{-- Original / Paid / Left of an opened line --}}
<div class="grid grid-cols-3 gap-2 text-center">
    <div class="min-w-0 rounded-xl border border-slate-200 bg-white px-1.5 py-2">
        <p class="text-[11px] font-semibold text-slate-500">{{ $firstLabel ?? 'Original' }}</p>
        <p class="text-sm font-bold text-slate-800">₹{{ number_format($row['amount'], 2) }}</p>
    </div>
    <div class="min-w-0 rounded-xl border border-slate-200 bg-white px-1.5 py-2">
        <p class="text-[11px] font-semibold text-slate-500">{{ $row['sign'] > 0 ? 'Received' : 'Paid' }}</p>
        <p class="text-sm font-bold text-slate-800">₹{{ number_format($row['paid'], 2) }}</p>
    </div>
    @if($row['extra'] > 0)
        <div class="min-w-0 rounded-xl border-2 border-sky-300 bg-sky-50 px-1.5 py-2">
            <p class="text-[11px] font-semibold text-sky-700">Extra paid</p>
            <p class="text-sm font-bold text-sky-800">₹{{ number_format($row['extra'], 2) }}</p>
        </div>
    @else
        <div class="min-w-0 rounded-xl border-2 {{ $row['left'] > 0 ? 'border-amber-400 bg-amber-50' : 'border-slate-200 bg-white' }} px-1.5 py-2">
            <p class="text-[11px] font-semibold {{ $row['left'] > 0 ? 'text-amber-700' : 'text-slate-500' }}">Left</p>
            <p class="text-sm font-bold {{ $row['left'] > 0 ? 'text-amber-800' : 'text-slate-500' }}">₹{{ number_format($row['left'], 2) }}</p>
        </div>
    @endif
</div>
