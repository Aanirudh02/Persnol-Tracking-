        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Wallets & balances</h2>
                <p class="text-sm text-slate-500 mt-1">Each active payment method can have its own opening balance and current wallet calculation.</p>
            </div>
            <div class="p-6 space-y-4">
                @foreach($wallets ?? [] as $wallet)
                    <form action="{{ route('wallets.update') }}" method="POST" class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm items-end border border-slate-100 rounded-xl p-4">
                        @csrf
                        <input type="hidden" name="payment_method" value="{{ $wallet->payment_method }}">
                        <div class="sm:col-span-4 font-bold text-slate-900">{{ $wallet->payment_method }}</div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_enabled" value="1" @checked($wallet->is_enabled)> Enable</label>
                        <div>
                            <label class="text-xs font-semibold text-slate-600">Opening ₹</label>
                            <input type="number" step="0.01" name="opening_balance" value="{{ $wallet->opening_balance }}" class="w-full mt-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-slate-600">As of</label>
                            <input type="date" name="opening_as_of" value="{{ optional($wallet->opening_as_of)->toDateString() ?? date('Y-m-d') }}" class="w-full mt-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        </div>
                        <button class="px-3 py-2 rounded-xl bg-slate-900 text-white font-semibold">Save</button>
                    </form>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Payment Types</h2>
                <p class="text-sm text-slate-500 mt-1">Manage the dynamic payment methods used across expenses, credits, payments, and dashboard totals.</p>
            </div>
            <div class="p-6 space-y-4">
                <form action="{{ route('options.store') }}" method="POST" class="flex gap-2">
                    @csrf
                    <input type="hidden" name="type" value="payment_method">
                    <input type="text" name="name" required placeholder="New payment method..." class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add</button>
                </form>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach($paymentMethods as $method)
                        <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 text-sm">
                            <div>
                                <span class="font-medium text-slate-800">{{ $method['name'] }}</span>
                                @if($method['is_system'])
                                    <span class="ml-2 text-[10px] text-slate-400">System</span>
                                @endif
                            </div>
                            @if(!$method['is_system'])
                                <form action="{{ route('options.destroy', $method['id']) }}" method="POST" onsubmit="return confirm('Delete this payment method?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
