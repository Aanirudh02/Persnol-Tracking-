@if($canChangeForAll)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Food Expense Mapping</h2>
                <p class="text-sm text-slate-500 mt-1">Use explicit categories for auto-created food and snack expenses instead of name-based guesses.</p>
            </div>
            <form action="{{ route('settings.system') }}" method="POST" class="p-6 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                @csrf
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Food default expense category</label>
                    <select name="food_default_expense_category_id" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                        <option value="">None</option>
                        @foreach($expenseCategories as $cat)
                            <option value="{{ $cat->id }}" @selected((string) $foodDefaultExpenseCategoryId === (string) $cat->id)>{{ $cat->option_label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Snack default expense category</label>
                    <select name="snack_default_expense_category_id" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                        <option value="">None</option>
                        @foreach($expenseCategories as $cat)
                            <option value="{{ $cat->id }}" @selected((string) $snackDefaultExpenseCategoryId === (string) $cat->id)>{{ $cat->option_label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="sm:col-span-2 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">Save food mapping</button>
            </form>
        </div>
@endif

        <!-- Category Management -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
                    🏷️ Manage Categories
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">Expense categories = money buckets (Food, Snacks, Petrol). Food/Snack categories = meal type on each item (Dinner, Tea/Coffee). Sub-items inherit the parent expense category — do not re-pick it.</p>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                <!-- Food Categories -->
                <div>
                    <h3 class="text-sm font-bold text-slate-700 mb-1">🍔 Food / Snack Categories</h3>
                    <p class="text-[10px] text-slate-400 mb-3">Meal types for what you ate (Dinner, Tea/Coffee, Tiffan…). Not money buckets.</p>
                    <form action="{{ route('categories.food.store') }}" method="POST" class="flex gap-2 mb-3">
                        @csrf
                        <input type="text" name="name" required placeholder="New category..." class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:ring-2 focus:ring-orange-400">
                        <button type="submit" class="px-3 py-2 rounded-xl bg-orange-500 text-white text-xs font-semibold hover:bg-orange-400 transition">+ Add</button>
                    </form>
                    <div class="space-y-1.5">
                        @forelse($foodCategories as $cat)
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-xs font-medium text-slate-700">{{ $cat->icon }} {{ $cat->name }}</span>
                                <form action="{{ route('categories.food.destroy', $cat) }}" method="POST" onsubmit="return confirm('Delete this category?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-400 hover:text-rose-600 text-xs">✕</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No custom food categories yet.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Activity Categories -->
                <div>
                    <h3 class="text-sm font-bold text-slate-700 mb-3">🎓 Activity Categories</h3>
                    <form action="{{ route('categories.activity.store') }}" method="POST" class="flex gap-2 mb-3">
                        @csrf
                        <input type="text" name="name" required placeholder="New category..." class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:ring-2 focus:ring-violet-400">
                        <button type="submit" class="px-3 py-2 rounded-xl bg-violet-600 text-white text-xs font-semibold hover:bg-violet-500 transition">+ Add</button>
                    </form>
                    <div class="space-y-1.5">
                        @forelse($activityCategories as $cat)
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-xs font-medium text-slate-700">{{ $cat->icon }} {{ $cat->name }}</span>
                                <form action="{{ route('categories.activity.destroy', $cat) }}" method="POST" onsubmit="return confirm('Delete this category?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-400 hover:text-rose-600 text-xs">✕</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No custom activity categories yet.</p>
                        @endforelse
                    </div>
                </div>

            </div>
        </div>
