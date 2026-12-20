<x-app-layout title="Food & Snacks">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Food & Snacks</h1>
                <p class="text-xs text-slate-500">Log what you ate or drank, as normal or personal. If the bill is already recorded, put the items under it, so it is not counted twice.</p>
            </div>
            <button type="button" data-food-open class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm self-start transition">
                + Add Food / Snack
            </button>
        </div>

        <nav class="scroll-tabs" aria-label="Food & Snacks">
            @foreach(['' => 'All', ...App\Models\FoodEntry::BOOKS] as $tab => $label)
                <a href="{{ route('food.index', array_filter(['book' => $tab])) }}" @class(['ct-tab', 'is-on' => (string) $book === $tab]) @if((string) $book === $tab) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @include('food._form', ['open' => request()->boolean('add') || session()->hasOldInput()])

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-3xl bg-white border border-slate-200 shadow-sm">
                <span class="text-xs font-semibold text-slate-400">Today's Snacks</span>
                <div class="text-2xl font-bold text-orange-500 mt-1">{{ $todaySnacks }}</div>
            </div>
            <div class="p-4 rounded-3xl bg-white border border-slate-200 shadow-sm">
                <span class="text-xs font-semibold text-slate-400">Weekly Snack Spend</span>
                <div class="text-2xl font-bold mt-1">₹{{ number_format($weeklySnackSpend, 0) }}</div>
            </div>
            <div class="p-4 rounded-3xl bg-white border border-slate-200 shadow-sm">
                <span class="text-xs font-semibold text-slate-400">Monthly Snack Spend</span>
                <div class="text-2xl font-bold mt-1">₹{{ number_format($monthlySnackSpend, 0) }}</div>
            </div>
            <div class="p-4 rounded-3xl bg-white border border-slate-200 shadow-sm">
                <span class="text-xs font-semibold text-slate-400">Top Snack</span>
                <div class="text-base font-bold text-indigo-600 mt-1 truncate">{{ $frequentSnacks->first()?->item_name ?? '—' }}</div>
            </div>
        </div>

        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-400 font-semibold border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4">Date</th>
                            <th class="py-3.5 px-4">Item</th>
                            <th class="py-3.5 px-4">Category</th>
                            <th class="py-3.5 px-4">Qty</th>
                            <th class="py-3.5 px-4">Amount</th>
                            <th class="py-3.5 px-4">Expense</th>
                            <th class="py-3.5 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($entries as $item)
                            <tr>
                                <td class="py-3 px-4 font-mono text-slate-500 whitespace-nowrap">{{ $item->date->format('d M') }}</td>
                                <td class="py-3 px-4 font-bold" data-under="₹{{ number_format($item->totalAmount(), 2) }}">{{ $item->item_name }}@if($item->book === 'personal')<span class="ml-1 inline-flex rounded-full border border-pink-200 bg-pink-50 px-2 py-0.5 text-[11px] font-bold text-pink-700">Personal</span>@endif<x-saved-note :text="$item->notes" /></td>
                                <td class="py-3 px-4">{{ $item->category?->name ?? '—' }}</td>
                                <td class="py-3 px-4">{{ $item->quantity }}</td>
                                <td class="py-3 px-4 font-bold">₹{{ number_format($item->totalAmount(), 2) }}@if((float) $item->gst_amount > 0) <span class="block text-[10px] text-slate-400">GST ₹{{ number_format($item->gst_amount, 2) }}</span>@endif</td>
                                <td class="py-3 px-4">
                                    @if($item->expense)
                                        <a href="{{ route('expenses.show', $item->expense) }}" class="text-sky-700 hover:underline">{{ $item->expense->description }}</a>
                                        @if($item->expense->expenseGroup)
                                            <span class="block text-[10px] text-slate-500">Group: {{ $item->expense->expenseGroup->name }}</span>
                                        @endif
                                    @elseif($item->personalExpense)
                                        <a href="{{ route('personal-expenses.show', $item->personalExpense) }}" class="text-sky-700 hover:underline">{{ $item->personalExpense->description }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="act-cell py-3 px-4 text-right">
                                    <x-row-actions :title="$item->item_name">
                                        <x-action-item onclick="document.getElementById('edit-food-{{ $item->id }}').classList.toggle('hidden')">Edit</x-action-item>
                                        <x-action-item :action="route('food.destroy', $item)" method="DELETE" danger :ask="[
                                            'title' => 'Delete this item?', 'message' => $item->item_name.' · ₹'.number_format($item->totalAmount(), 2).' · '.$item->date->format('d M Y'), 'field' => 'confirmed',
                                            'choices' => [['value' => '1', 'label' => 'Delete', 'detail' => 'It is removed from Food & Snacks.', 'tone' => 'danger']],
                                        ]">Delete</x-action-item>
                                    </x-row-actions>
                                </td>
                            </tr>
                            <tr id="edit-food-{{ $item->id }}" class="hidden bg-slate-50">
                                <td colspan="7" class="p-4">
                                    <form action="{{ route('food.update', $item) }}" method="POST" class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
                                        @csrf
                                        @method('PUT')
                                        <input type="text" name="item_name" value="{{ $item->item_name }}" required class="px-2 py-2 border border-slate-300 rounded-xl">
                                        <select name="category_id" class="px-2 py-2 border border-slate-300 rounded-xl">
                                            <option value="">Category</option>
                                            @foreach($categories as $c)
                                                <option value="{{ $c->id }}" @selected($item->category_id === $c->id)>{{ $c->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" name="quantity" value="{{ $item->quantity }}" min="1" class="px-2 py-2 border border-slate-300 rounded-xl">
                                        <input type="number" step="0.01" name="amount" value="{{ $item->amount }}" class="px-2 py-2 border border-slate-300 rounded-xl">
                                        <input type="number" step="0.01" min="0" name="gst_amount" value="{{ $item->gst_amount }}" placeholder="GST ₹" class="px-2 py-2 border border-slate-300 rounded-xl">
                                        <input type="date" name="date" value="{{ $item->date->toDateString() }}" class="px-2 py-2 border border-slate-300 rounded-xl">
                                        <input type="text" name="location" value="{{ $item->location }}" placeholder="Location" class="px-2 py-2 border border-slate-300 rounded-xl">
                                        @if(! $item->expense && ! $item->personalExpense)
                                            <select name="book" aria-label="Normal or personal" class="px-2 py-2 border border-slate-300 rounded-xl">
                                                @foreach(App\Models\FoodEntry::BOOKS as $key => $label)
                                                    <option value="{{ $key }}" @selected($item->book === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        @if($item->book === 'normal')
                                        <select name="parent_expense_id" class="px-2 py-2 border border-slate-300 rounded-xl sm:col-span-2">
                                            <option value="">No linked expense</option>
                                            @if($item->auto_create_expense && $item->expense_id && ! $parentExpenses->contains('id', $item->expense_id))
                                                <option value="{{ $item->expense_id }}" selected>Its own expense #{{ $item->expense_id }} (auto-created)</option>
                                            @endif
                                            @foreach($parentExpenses as $pe)
                                                <option value="{{ $pe->id }}" @selected($item->expense_id === $pe->id) @disabled($pe->remaining_amount <= 0 && $item->expense_id !== $pe->id)>{{ $pe->description }} · ₹{{ number_format($pe->remaining_amount, 2) }} remaining</option>
                                            @endforeach
                                        </select>
                                        @endif
                                        <input type="text" name="notes" value="{{ $item->notes }}" placeholder="Notes" class="px-2 py-2 border border-slate-300 rounded-xl sm:col-span-2">
                                        <label class="flex items-center gap-2"><input type="checkbox" name="is_snack" value="1" @checked($item->is_snack)> Snack</label>
                                        <button class="px-3 py-2 rounded-xl bg-slate-900 text-white font-semibold">Save</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-slate-400">{{ ['normal' => 'No normal food entries yet.', 'personal' => 'No personal food entries yet.'][$book] ?? 'No food entries yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $entries->links() }}</div>
        </div>
    </div>

</x-app-layout>
