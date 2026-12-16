{{-- Add split. $friends, $paymentMethods, $selectedFriendId (optional) --}}
<div id="add-split-modal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black/60 p-3 sm:p-6 backdrop-blur-sm" onclick="if(event.target === this) this.classList.add('hidden')">
    <div class="flex min-h-full items-center justify-center py-2 sm:py-6">
        <div class="w-full max-w-2xl max-h-[92vh] flex flex-col rounded-3xl border border-slate-200 bg-white shadow-2xl overflow-hidden my-auto" onclick="event.stopPropagation()">
            <div class="p-4 sm:p-6 pb-3 border-b border-slate-100 flex items-center justify-between shrink-0 bg-white">
                <div>
                    <h3 class="text-lg font-bold text-slate-900">Add Split Record</h3>
                    <p class="text-xs text-slate-500">This does not add an expense. To split an expense, use its Add form.</p>
                </div>
                <button type="button" onclick="document.getElementById('add-split-modal').classList.add('hidden')" class="text-2xl font-bold text-slate-400 hover:text-slate-600 transition p-1">&times;</button>
            </div>

            <div class="overflow-y-auto p-4 sm:p-6 pt-3 flex-1 space-y-4">
                <form action="{{ route('friend-splits.store') }}" method="POST" class="space-y-4 text-sm" id="split-form">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Friend</label>
                            <select name="friend_id" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                                @foreach($friends as $splitFriend)
                                    <option value="{{ $splitFriend->id }}" @selected(($selectedFriendId ?? null) === $splitFriend->id)>{{ $splitFriend->listName() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Date</label>
                            <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Description</label>
                        <input type="text" name="description" required placeholder="Dinner, cab fare, tickets..." class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Total amount</label>
                            <input type="number" step="0.01" name="total_amount" id="split-total-amount" min="0.01" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Your share</label>
                            <input type="number" step="0.01" name="my_share" id="split-my-share" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Friend share</label>
                            <input type="number" step="0.01" name="friend_share" id="split-friend-share" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block font-semibold text-slate-700">Who paid?</label>
                                <select name="paid_by_mode" id="split-paid-mode" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5">
                                    <option value="me">I paid</option>
                                    <option value="friend">Friend paid</option>
                                    <option value="split">Split payment</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block font-semibold text-slate-700">Paid by me</label>
                                <input type="number" step="0.01" name="paid_by_me_amount" id="split-paid-by-me" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5">
                            </div>
                            <div>
                                <label class="mb-1 block font-semibold text-slate-700">Paid by friend</label>
                                <input type="number" step="0.01" name="paid_by_friend_amount" id="split-paid-by-friend" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5">
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            <button type="button" onclick="window.fillEqualSplit()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100 transition">Equal split</button>
                            <button type="button" onclick="window.fillFullMine()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100 transition">All mine</button>
                            <button type="button" onclick="window.fillFullFriend()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100 transition">All friend</button>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Payment method</label>
                        <select name="payment_method" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5">
                            @foreach($paymentMethods as $method)
                                <option value="{{ $method }}">{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Notes</label>
                        <textarea name="notes" rows="2" placeholder="Any optional notes or context..." class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5"></textarea>
                    </div>

                    <div class="pt-2 sticky bottom-0 bg-white pb-1">
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 py-3 font-semibold text-white shadow-md shadow-indigo-600/20 transition hover:bg-indigo-500 text-sm">Save Split Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    window.fillEqualSplit = function () {
        const total = Number(document.getElementById('split-total-amount').value || 0);
        const half = (total / 2).toFixed(2);
        document.getElementById('split-my-share').value = half;
        document.getElementById('split-friend-share').value = (total - Number(half)).toFixed(2);
    };

    window.fillFullMine = function () {
        const total = Number(document.getElementById('split-total-amount').value || 0).toFixed(2);
        document.getElementById('split-my-share').value = total;
        document.getElementById('split-friend-share').value = '0.00';
    };

    window.fillFullFriend = function () {
        const total = Number(document.getElementById('split-total-amount').value || 0).toFixed(2);
        document.getElementById('split-my-share').value = '0.00';
        document.getElementById('split-friend-share').value = total;
    };

    window.updatePaidAmounts = function () {
        const total = Number(document.getElementById('split-total-amount').value || 0);
        const mode = document.getElementById('split-paid-mode').value;
        const paidByMe = document.getElementById('split-paid-by-me');
        const paidByFriend = document.getElementById('split-paid-by-friend');

        if (mode === 'me') {
            paidByMe.value = total.toFixed(2);
            paidByFriend.value = '0.00';
            paidByMe.readOnly = true;
            paidByFriend.readOnly = true;
        } else if (mode === 'friend') {
            paidByMe.value = '0.00';
            paidByFriend.value = total.toFixed(2);
            paidByMe.readOnly = true;
            paidByFriend.readOnly = true;
        } else {
            if (!paidByMe.value) paidByMe.value = (total / 2).toFixed(2);
            if (!paidByFriend.value) paidByFriend.value = (total - Number(paidByMe.value || 0)).toFixed(2);
            paidByMe.readOnly = false;
            paidByFriend.readOnly = false;
        }
    };

    document.getElementById('split-total-amount')?.addEventListener('input', () => {
        window.updatePaidAmounts();
    });
    document.getElementById('split-paid-mode')?.addEventListener('change', () => {
        window.updatePaidAmounts();
    });
    window.updatePaidAmounts();
</script>
