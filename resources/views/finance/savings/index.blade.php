<x-app-layout title="Savings & Goals">
    @php
        $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
        $goalValues = fn (array $row): string => json_encode([
            'name' => $row['name'],
            'target_amount' => $row['target'] ?? '',
            'target_date' => $row['goal']?->target_date?->toDateString() ?? '',
            'notes' => $row['goal']?->notes ?? '',
        ]);
        $emptyGoal = json_encode(['name' => '', 'target_amount' => '', 'target_date' => '', 'notes' => '']);
    @endphp
    <div class="space-y-6" data-recurring>
        <!-- Header -->
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-black tracking-tight text-slate-900">Savings & Funds</h1>
                <p class="text-xs text-slate-500">Track and allocate your savings, emergency funds, and goal deposits.</p>
            </div>
            <button onclick="document.getElementById('add-saving-modal').classList.remove('hidden'); document.getElementById('add-saving-modal').classList.add('flex');" class="inline-flex items-center gap-2 rounded-2xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow-md hover:bg-indigo-700 transition active:scale-95 shrink-0 self-start whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                Record Savings
            </button>
        </div>

        <!-- Metric Summary Cards -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Saved Pool</span>
                <div class="mt-1 text-lg font-black [overflow-wrap:anywhere] sm:text-2xl text-slate-900">₹{{ number_format($totalSaved, 2) }}</div>
                <span class="text-[11px] text-slate-500">Lifetime accumulated</span>
            </div>
            <div class="rounded-3xl border border-emerald-100 bg-emerald-50/50 p-4 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Net Usable Savings</span>
                <div class="mt-1 text-lg font-black [overflow-wrap:anywhere] sm:text-2xl text-emerald-700">₹{{ number_format($netAvailable, 2) }}</div>
                <span class="text-[11px] text-emerald-600 font-semibold">Available balance</span>
            </div>
            <div class="rounded-3xl border border-indigo-100 bg-indigo-50/50 p-4 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Saved This Month</span>
                <div class="mt-1 text-lg font-black [overflow-wrap:anywhere] sm:text-2xl text-indigo-700">₹{{ number_format($currentMonthSaved, 2) }}</div>
                <span class="text-[11px] text-indigo-600 font-semibold">Current month</span>
            </div>
            <div class="rounded-3xl border border-rose-100 bg-rose-50/50 p-4 shadow-sm">
                <span class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Total Withdrawn</span>
                <div class="mt-1 text-lg font-black [overflow-wrap:anywhere] sm:text-2xl text-rose-700">₹{{ number_format($withdrawnTotal, 2) }}</div>
                <span class="text-[11px] text-rose-600 font-semibold">Utilized from savings</span>
            </div>
        </div>

        <section class="rc-card" aria-labelledby="savings-goals">
            <div class="rc-card-head justify-between">
                <h2 id="savings-goals">Goals</h2>
                <button type="button" class="hub-more cursor-pointer" data-rec-open="goal" data-action="{{ route('savings-goals.store') }}" data-name="Add goal" data-values="{{ $emptyGoal }}">+ Add goal</button>
            </div>
            @if($goalProgress->isEmpty())
                <p class="p-6 text-center text-sm text-slate-500">No goals yet. Add one, then pick its name when you record savings.</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach($goalProgress as $row)
                        <li class="flex flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4 sm:px-5">
                            <div class="min-w-0 flex-1 basis-64">
                                <p class="flex flex-wrap items-baseline justify-between gap-x-4">
                                    <b class="min-w-0 text-slate-900 [overflow-wrap:anywhere]">{{ $row['name'] }}</b>
                                    <span class="text-sm tabular-nums text-slate-700"><b>{{ $money($row['saved']) }}</b>{{ $row['goal'] ? ' of '.$money($row['target']) : ' saved' }}</span>
                                </p>
                                @if($row['goal'])
                                    <div class="my-2 h-2 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="{{ $row['percent'] }}% saved"><div @class(['h-full rounded-full', 'bg-emerald-600' => $row['left'] <= 0, 'bg-slate-700' => $row['left'] > 0]) style="width: {{ $row['percent'] }}%"></div></div>
                                    <p class="text-sm text-slate-600">
                                        @if($row['left'] <= 0)
                                            <span class="font-semibold text-emerald-700">Reached</span>
                                        @elseif($row['isLate'])
                                            {{ $money($row['left']) }} left. <span class="font-semibold text-rose-700">The date, {{ $row['goal']->target_date->format('d M Y') }}, has passed.</span>
                                        @elseif($row['monthly'])
                                            {{ $money($row['left']) }} left. Save {{ $money($row['monthly']) }} {{ $row['months'] === 1 ? 'this month' : 'a month' }} to make it by {{ $row['goal']->target_date->format('d M Y') }}.
                                        @else
                                            {{ $money($row['left']) }} left.
                                        @endif
                                    </p>
                                    @if($row['goal']->notes)
                                        <p class="text-xs text-slate-500">{{ $row['goal']->notes }}</p>
                                    @endif
                                @else
                                    <p class="text-sm text-slate-500">No target yet.</p>
                                @endif
                            </div>
                            <div class="rc-do">
                                <button type="button" class="ra-btn" data-save-for="{{ $row['name'] }}" aria-label="Add money: {{ $row['name'] }}">Add money</button>
                                @if($row['goal'])
                                    <x-row-actions label="More" :title="$row['name']">
                                        <x-action-item data-rec-open="goal" :data-action="route('savings-goals.update', $row['goal'])" data-name="Edit goal" :data-values="$goalValues($row)">Edit</x-action-item>
                                        <x-action-item :action="route('savings-goals.destroy', $row['goal'])" method="DELETE" danger :ask="[
                                            'title' => 'Delete '.$row['name'].'?', 'message' => 'Only the target goes. The savings stay.', 'field' => 'confirmed',
                                            'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'No savings record is changed.', 'tone' => 'danger']],
                                        ]">Delete</x-action-item>
                                    </x-row-actions>
                                @else
                                    <button type="button" class="ra-btn" data-rec-open="goal" data-action="{{ route('savings-goals.store') }}" data-name="Set target" data-values="{{ $goalValues($row) }}" aria-label="Set target: {{ $row['name'] }}">Set target</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <!-- Filter bar -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm text-xs">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <span class="font-bold text-slate-500 uppercase">Goal:</span>
                <a href="{{ route('savings.index') }}" class="rounded-xl px-3 py-1.5 font-bold transition {{ !request('goal') ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">All</a>
                @foreach($goals as $goal)
                    <a href="{{ route('savings.index', ['goal' => $goal]) }}" class="rounded-xl px-3 py-1.5 font-bold transition {{ request('goal') === $goal ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $goal }}</a>
                @endforeach
            </div>
        </div>

        <!-- Savings List -->
        <div class="rounded-3xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="divide-y divide-slate-100">
                @forelse($savings as $saving)
                    <div class="p-5 text-sm hover:bg-slate-50/50 transition space-y-3">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2 [overflow-wrap:anywhere]">
                                    <span class="font-black text-slate-900 text-base">{{ $saving->source }}</span>
                                    @if($saving->goal_or_category)
                                        <span class="rounded-lg bg-indigo-50 border border-indigo-100 px-2 py-0.5 text-xs font-bold text-indigo-700">🎯 {{ $saving->goal_or_category }}</span>
                                    @endif
                                    <span class="rounded-lg border px-2 py-0.5 text-[10px] font-bold uppercase {{ $saving->statusBadgeColor() }}">{{ $saving->status }}</span>
                                </div>
                                <p class="text-xs text-slate-500">{{ $saving->saved_date->format('d M Y') }} · Added on {{ $saving->created_at->format('h:i A') }}</p>
                                @if($saving->notes)
                                    <p class="text-xs text-slate-600 bg-slate-50 p-2 rounded-xl border border-slate-100 inline-block">{{ $saving->notes }}</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 lg:shrink-0 lg:justify-end lg:text-right">
                                <div>
                                    <div class="text-xs uppercase font-bold text-slate-400">Available / Original</div>
                                    <div class="text-lg font-black text-slate-900">
                                        <span class="text-emerald-600">₹{{ number_format($saving->netAvailable(), 2) }}</span>
                                        <span class="text-slate-400 text-sm font-normal"> / ₹{{ number_format($saving->amount, 2) }}</span>
                                    </div>
                                    @if($saving->withdrawn_amount > 0)
                                        <div class="text-[11px] font-semibold text-rose-500">₹{{ number_format($saving->withdrawn_amount, 2) }} withdrawn</div>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2">
                                    @if($saving->netAvailable() > 0 && $saving->status === 'active')
                                        <button onclick="openWithdrawModal('{{ $saving->id }}', '{{ $saving->source }}', '{{ $saving->netAvailable() }}')" class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100 transition">
                                            Withdraw
                                        </button>
                                    @endif
                                    <a href="{{ route('savings.edit', $saving) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50">Edit</a>
                                    <form action="{{ route('savings.destroy', $saving) }}" method="POST" onsubmit="return confirm('Delete this savings entry?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-100">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="p-12 text-center text-slate-400">
                        <p class="text-base font-bold text-slate-700">No savings records found</p>
                        <p class="text-xs text-slate-400 mt-1">Start setting aside money into your savings and goals.</p>
                    </div>
                @endforelse
            </div>
            @if($savings->hasPages())
                <div class="p-4 border-t border-slate-100">{{ $savings->links() }}</div>
            @endif
        </div>

        <dialog id="rec-goal" class="bulk-dialog" aria-labelledby="rec-goal-title">
            <form method="POST" action="" novalidate data-rec-names="{{ $goalProgress->whereNotNull('goal')->pluck('name')->toJson() }}">
                @csrf
                <div class="bulk-dialog-head">
                    <h2 id="rec-goal-title" data-rec-name></h2>
                    <button type="button" class="bulk-x" data-rec-close aria-label="Close">&times;</button>
                </div>
                <label><span class="bulk-label">Name</span><input type="text" name="name" required maxlength="100" class="bulk-field mt-1" autocomplete="off" placeholder="e.g. Laptop"></label>
                <label><span class="bulk-label">How much to save</span><input type="number" name="target_amount" required min="1" max="9999999999" step="0.01" inputmode="decimal" class="bulk-field mt-1" autocomplete="off" placeholder="0.00"></label>
                <label><span class="bulk-label">By when <small>optional</small></span><input type="date" name="target_date" class="bulk-field mt-1"></label>
                <label><span class="bulk-label">Note <small>optional</small></span><input type="text" name="notes" maxlength="255" class="bulk-field mt-1" autocomplete="off"></label>
                <div class="bulk-dialog-foot">
                    <button type="button" class="bulk-btn" data-rec-close>Cancel</button>
                    <button type="submit" class="bulk-btn rec-dark">Save</button>
                </div>
            </form>
        </dialog>
    </div>

    <datalist id="goal-names">
        @foreach($goalNames as $goalName)
            <option value="{{ $goalName }}"></option>
        @endforeach
    </datalist>

    <!-- Record Savings Modal -->
    <div id="add-saving-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
        <div class="w-full max-w-lg rounded-3xl border border-slate-200 bg-white p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-black text-slate-900">Record New Savings</h3>
                <button type="button" onclick="document.getElementById('add-saving-modal').classList.add('hidden'); document.getElementById('add-saving-modal').classList.remove('flex');" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100">&times;</button>
            </div>
            <form action="{{ route('savings.store') }}" method="POST" class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                @csrf
                <div class="sm:col-span-2">
                    <label class="font-bold text-slate-700">Amount Saved (₹)</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required placeholder="5000.00" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-base font-black text-indigo-600">
                </div>
                <div>
                    <label class="font-bold text-slate-700">Source / How it came</label>
                    <input type="text" name="source" required placeholder="Salary, Gift, Side gig..." class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold">
                </div>
                <div>
                    <label class="font-bold text-slate-700">Goal / Fund Allocation</label>
                    <input type="text" name="goal_or_category" list="goal-names" autocomplete="off" placeholder="Emergency, Bike, Vacation..." class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold">
                </div>
                <div>
                    <label class="font-bold text-slate-700">Date Saved</label>
                    <input type="date" name="saved_date" value="{{ date('Y-m-d') }}" required class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="font-bold text-slate-700">Status</label>
                    <select name="status" class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold">
                        <option value="active">Active (Available)</option>
                        <option value="locked">Locked (Reserved)</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="font-bold text-slate-700">Notes</label>
                    <textarea name="notes" rows="2" placeholder="Optional notes..." class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs"></textarea>
                </div>
                <div class="sm:col-span-2 flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('add-saving-modal').classList.add('hidden'); document.getElementById('add-saving-modal').classList.remove('flex');" class="rounded-xl border border-slate-200 px-4 py-2 text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="rounded-xl bg-indigo-600 px-5 py-2 font-bold text-white shadow-md hover:bg-indigo-700">Save Deposit</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Withdraw Modal -->
    <div id="withdraw-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-black text-slate-900">Withdraw from Savings</h3>
                <button type="button" onclick="document.getElementById('withdraw-modal').classList.add('hidden'); document.getElementById('withdraw-modal').classList.remove('flex');" class="rounded-xl p-1.5 text-slate-400 hover:bg-slate-100">&times;</button>
            </div>
            <form id="withdraw-form" method="POST" class="space-y-3 text-sm">
                @csrf
                <div>
                    <label class="font-bold text-slate-700">Withdrawal Amount (₹)</label>
                    <input type="number" step="0.01" min="0.01" name="withdraw_amount" id="withdraw-amount-input" required class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-base font-black text-rose-600">
                    <p class="text-xs text-slate-500 mt-1" id="max-withdraw-label">Max available: ₹0.00</p>
                </div>
                <div>
                    <label class="font-bold text-slate-700">Withdrawal Purpose / Notes</label>
                    <input type="text" name="notes" placeholder="Used for emergency repair, bill, etc." class="mt-1 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold">
                </div>
                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('withdraw-modal').classList.add('hidden'); document.getElementById('withdraw-modal').classList.remove('flex');" class="rounded-xl border border-slate-200 px-4 py-2 text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button type="submit" class="rounded-xl bg-rose-600 px-5 py-2 font-bold text-white shadow-md hover:bg-rose-700">Confirm Withdrawal</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-save-for]').forEach((button) => button.addEventListener('click', () => {
            const modal = document.getElementById('add-saving-modal');
            modal.querySelector('[name="goal_or_category"]').value = button.dataset.saveFor;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            modal.querySelector('[name="amount"]').focus();
        }));

        function openWithdrawModal(id, source, maxAmount) {
            const form = document.getElementById('withdraw-form');
            form.action = `/finance/savings/${id}/withdraw`;
            const input = document.getElementById('withdraw-amount-input');
            input.max = maxAmount;
            input.value = maxAmount;
            document.getElementById('max-withdraw-label').textContent = `Max available for "${source}": ₹${Number(maxAmount).toFixed(2)}`;
            document.getElementById('withdraw-modal').classList.remove('hidden');
            document.getElementById('withdraw-modal').classList.add('flex');
        }
    </script>
</x-app-layout>
