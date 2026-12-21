<?php

namespace App\Http\Controllers;

use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\FoodCategory;
use App\Models\FoodEntry;
use App\Models\Setting;
use App\Services\FoodPersonalExpenseService;
use App\Services\OptionsService;
use App\Services\PersonalPayerService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FoodController extends Controller
{
    public function __construct(private FoodPersonalExpenseService $personalExpenses) {}

    public function index(Request $request, OptionsService $options, PersonalPayerService $payers)
    {
        $user = $request->user();
        $today = Carbon::today()->toDateString();
        $startOfWeek = Carbon::today()->startOfWeek()->toDateString();
        $startOfMonth = Carbon::today()->startOfMonth()->toDateString();
        $book = array_key_exists((string) $request->query('book'), FoodEntry::BOOKS) ? $request->query('book') : null;
        $food = fn (): Builder => FoodEntry::query()->where('user_id', $user->id)->when($book, fn (Builder $query) => $query->where('book', $book));

        $todaySnacks = $food()
            ->where('date', $today)
            ->where('is_snack', true)
            ->count();

        $weeklySnackSpend = (float) $food()
            ->where('date', '>=', $startOfWeek)
            ->where('is_snack', true)
            ->sum(DB::raw('amount + gst_amount'));

        $monthlySnackSpend = (float) $food()
            ->where('date', '>=', $startOfMonth)
            ->where('is_snack', true)
            ->sum(DB::raw('amount + gst_amount'));

        $frequentSnacks = $food()
            ->where('is_snack', true)
            ->select('item_name', DB::raw('count(*) as count'), DB::raw('sum(amount + gst_amount) as total_spent'))
            ->groupBy('item_name')
            ->orderByDesc('count')
            ->take(5)
            ->get();

        $query = $food()->with(['category', 'expense.expenseGroup', 'personalExpense']);
        if ($request->filled('is_snack')) {
            $query->where('is_snack', $request->boolean('is_snack'));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $entries = $query->orderByDesc('date')->orderByDesc('created_at')->paginate(15)->withQueryString();
        $categories = FoodCategory::query()->usableBy($user->id)->orderBy('name')->get();
        $paymentMethods = $options->names('payment_method');
        $parentExpenses = Expense::where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_approximate', false)
            ->with(['expenseGroup'])
            ->withSum('subItems as sub_items_total', 'amount')
            ->withSum('subItems as sub_items_gst_total', 'gst_amount')
            ->withSum('foodEntries as food_entries_total', 'amount')
            ->withSum('foodEntries as food_entries_gst_total', 'gst_amount')
            ->latest()
            ->take(40)
            ->get();
        $parentExpenses->each(function (Expense $expense): void {
            $capacity = $expense->isSplit() ? $expense->originalBillTotal() : $expense->totalAmount();
            $consumed = (float) ($expense->sub_items_total ?? 0) + (float) ($expense->sub_items_gst_total ?? 0) + (float) ($expense->food_entries_total ?? 0) + (float) ($expense->food_entries_gst_total ?? 0);
            $expense->remaining_amount = round(max(0, $capacity - $consumed), 2);
        });

        $familyMembers = FamilyMember::query()->where('user_id', $user->id)->orderBy('name')->pluck('name')->reject(fn (string $name): bool => strcasecmp($name, 'Me') === 0)->values();
        $myPartDefault = $payers->defaultChoice($user->id) ?: 'adjustment';

        return view('food.index', compact(
            'book',
            'familyMembers',
            'myPartDefault',
            'entries',
            'categories',
            'todaySnacks',
            'weeklySnackSpend',
            'monthlySnackSpend',
            'frequentSnacks',
            'paymentMethods',
            'parentExpenses'
        ));
    }

    public function store(Request $request, OptionsService $options)
    {
        // Quick Add sends one item as item_name / amount / quantity (and create_expense) instead of items[]
        if (! $request->has('items') && $request->has('item_name')) {
            $request->merge([
                'items' => [[
                    'item_name' => $request->input('item_name'),
                    'amount' => $request->input('amount'),
                    'quantity' => $request->input('quantity'),
                ]],
                'expense_mode' => $request->boolean('create_expense') ? 'separate' : 'none',
            ]);
            $request->request->remove('amount');
        }

        $validated = $request->validate([
            'item_count' => 'nullable|integer|min:1',
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'nullable|string|max:100',
            'items.*.category_id' => ['nullable', FoodCategory::usableRule($request->user()->id)],
            'items.*.quantity' => 'nullable|integer|min:1',
            'items.*.amount' => 'nullable|numeric|min:0',
            'gst_amount' => 'nullable|numeric|min:0',
            'is_snack' => 'nullable|boolean',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i,H:i:s',
            'location' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'expense_mode' => 'nullable|in:none,separate,sub_item,voluntary',
            'parent_expense_id' => 'nullable|required_if:expense_mode,sub_item|exists:expenses,id',
            'payment_method' => 'nullable|string|max:50',
            'book' => ['nullable', Rule::in(array_keys(FoodEntry::BOOKS))],
            'done_by' => 'nullable|string|max:100',
            'my_part' => ['nullable', Rule::in(PersonalPayerService::MY_PART_CHOICES)],
        ], [
            'parent_expense_id.required_if' => 'Pick the expense to put these items under.',
        ]);

        $items = collect($validated['items'])
            ->map(fn ($row) => [
                'item_name' => trim((string) ($row['item_name'] ?? '')),
                'category_id' => $row['category_id'] ?? null,
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'amount' => (float) ($row['amount'] ?? 0),
            ])
            ->filter(fn ($row) => $row['item_name'] !== '')
            ->values();

        if ($items->isEmpty()) {
            $field = $request->has('item_name') ? 'item_name' : 'items.0.item_name';

            return back()->withInput()->withErrors([$field => 'Enter at least one item name.']);
        }

        $dailyRecord = DailyRecord::forUserOnDate($request->user()->id, $validated['date']);

        $book = $validated['book'] ?? 'normal';
        // Personal items never go under a normal expense
        $parentExpenseId = $book === 'normal' && filled($validated['parent_expense_id'] ?? null) ? (int) $validated['parent_expense_id'] : null;
        $mode = $validated['expense_mode'] ?? 'none';
        if ($parentExpenseId) {
            $mode = 'sub_item';
        }

        $totalAmount = (float) $items->sum('amount');
        $gstAmount = round((float) ($validated['gst_amount'] ?? 0), 2);
        $names = $items->pluck('item_name')->implode(', ');
        $expenseId = null;
        $personalExpenseId = null;
        $autoCreated = false;
        $allocatedGst = $items->map(function (array $row, int $index) use ($items, $totalAmount, $gstAmount): array {
            $row['gst_amount'] = $index === $items->count() - 1
                ? 0
                : ($totalAmount > 0 ? round($gstAmount * ((float) $row['amount'] / $totalAmount), 2) : 0);

            return $row;
        })->values();
        if ($allocatedGst->isNotEmpty()) {
            $allocatedGst = $allocatedGst->map(function (array $row, int $index) use ($allocatedGst, $gstAmount): array {
                if ($index === $allocatedGst->count() - 1) {
                    $row['gst_amount'] = round($gstAmount - (float) $allocatedGst->slice(0, $index)->sum('gst_amount'), 2);
                }

                return $row;
            });
        }

        if ($mode === 'sub_item' && $parentExpenseId) {
            $parent = Expense::where('user_id', $request->user()->id)->whereNull('parent_id')->findOrFail($parentExpenseId);
            if ($totalAmount + $gstAmount > $parent->remainingAmount()) {
                return back()->withInput()->withErrors(['parent_expense_id' => 'The food items exceed the remaining amount of the selected expense.']);
            }
            $expenseId = $parent->id;
        }

        // Expense + entries are written together so a failure can't leave an orphan expense
        DB::transaction(function () use ($request, $validated, $options, $mode, $book, $allocatedGst, $dailyRecord, $totalAmount, $gstAmount, $names, &$expenseId, &$personalExpenseId, &$autoCreated): void {
            $addsExpense = in_array($mode, ['separate', 'voluntary'], true) && $totalAmount + $gstAmount > 0;
            $defaultMethod = $validated['payment_method'] ?? ($options->names('payment_method')[0] ?? 'Cash');

            if ($addsExpense && $book === 'personal') {
                $personalExpenseId = $this->personalExpenses->create($request->user()->id, $request->boolean('is_snack'), [
                    'description' => $names, 'amount' => $totalAmount, 'gst_amount' => $gstAmount, 'date' => $validated['date'],
                    'time' => $validated['time'] ?? Carbon::now()->format('H:i'), 'payment_method' => $defaultMethod, 'is_voluntary' => $mode === 'voluntary',
                    'done_by' => $validated['done_by'] ?? null, 'my_part' => $validated['my_part'] ?? null,
                ])->id;
                $autoCreated = true;
            } elseif ($addsExpense) {
                $expCat = null;
                $categories = fn () => ExpenseCategory::query()->usableBy($request->user()->id);
                if ($mode === 'voluntary') {
                    $expCat = $categories()->where('is_voluntary', true)->first()
                        ?? $categories()->whereRaw('LOWER(name) = ?', ['voluntary'])->first();
                } else {
                    $settingKey = $request->boolean('is_snack')
                        ? 'snack_default_expense_category_id'
                        : 'food_default_expense_category_id';
                    $categoryId = Setting::getVal($settingKey);
                    if ($categoryId) {
                        $expCat = $categories()->find($categoryId)?->mergeTarget();
                        if ($expCat?->is_archived) {
                            $expCat = null;
                        }
                    }
                    if (! $expCat) {
                        $catName = $request->boolean('is_snack') ? 'Snacks' : 'Food';
                        $expCat = $categories()->whereRaw('LOWER(name) = ?', [strtolower($catName)])->first()
                            ?? ExpenseCategory::firstOrCreate(
                                ['name' => $catName, 'user_id' => null],
                                ['icon' => $request->boolean('is_snack') ? 'cookie' : 'utensils', 'color' => '#f97316', 'is_archived' => false, 'is_voluntary' => false]
                            );
                    }
                }

                $expense = Expense::create([
                    'user_id' => $request->user()->id,
                    'daily_record_id' => $dailyRecord->id,
                    'category_id' => $expCat?->id,
                    'parent_id' => null,
                    'description' => $names,
                    'amount' => $totalAmount,
                    'gst_amount' => $gstAmount,
                    'date' => $validated['date'],
                    'time' => $validated['time'] ?? Carbon::now()->format('H:i'),
                    'payment_method' => $defaultMethod,
                    'notes' => '(From Food / Snack log)',
                    'is_voluntary' => $mode === 'voluntary',
                    'paid_by' => 'Me',
                    'paid_by_type' => 'me',
                ]);
                $expenseId = $expense->id;
                $autoCreated = true;
            }

            foreach ($allocatedGst as $row) {
                FoodEntry::create([
                    'user_id' => $request->user()->id,
                    'daily_record_id' => $dailyRecord->id,
                    'category_id' => $row['category_id'],
                    'expense_id' => $expenseId,
                    'book' => $book,
                    'personal_expense_id' => $personalExpenseId,
                    'auto_create_expense' => $autoCreated,
                    'item_name' => $row['item_name'],
                    'is_snack' => $request->boolean('is_snack'),
                    'quantity' => $row['quantity'],
                    'amount' => $row['amount'],
                    'gst_amount' => $row['gst_amount'],
                    'date' => $validated['date'],
                    'time' => $validated['time'] ?? Carbon::now()->format('H:i'),
                    'location' => $validated['location'] ?? null,
                    'paid_by' => 'Me',
                    'notes' => $validated['notes'] ?? null,
                ]);
            }
        });

        $msg = $items->count().' food/snack item(s) recorded!';
        if ($mode === 'sub_item' && $expenseId) {
            $msg .= ' Linked under existing expense.';
        } elseif ($autoCreated) {
            $msg .= ($book === 'personal' ? ' Personal expense ₹' : ' Linked expense ₹').number_format($totalAmount, 2).'.';
        }

        // Save & add another opens the form again for the next entry
        $redirect = route('food.index', array_filter([
            'book' => $request->filled('from_book') ? $book : null,
            'is_snack' => $request->boolean('is_snack') ? 1 : null,
            'add' => $request->boolean('add_another') ? 1 : null,
            'for' => $request->boolean('add_another') && $book === 'personal' ? $book : null,
        ]));

        return redirect($redirect)->with('success', $msg);
    }

    public function update(Request $request, FoodEntry $food)
    {
        if ($food->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'item_name' => 'required|string|max:100',
            'category_id' => ['nullable', FoodCategory::usableRule($request->user()->id)],
            'quantity' => 'nullable|integer|min:1',
            'amount' => 'nullable|numeric|min:0',
            'gst_amount' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i,H:i:s',
            'location' => 'nullable|string|max:100',
            'is_snack' => 'nullable|boolean',
            'parent_expense_id' => 'nullable|exists:expenses,id',
            'notes' => 'nullable|string',
            'book' => ['nullable', Rule::in(array_keys(FoodEntry::BOOKS))],
        ]);

        // An item with an expense stays in that expense's list
        $hasExpense = $food->expense_id !== null || $food->personalExpense !== null;
        $book = $hasExpense ? $food->book : ($validated['book'] ?? $food->book);
        if ($book === 'personal' && filled($validated['parent_expense_id'] ?? null)) {
            return back()->withInput()->withErrors(['parent_expense_id' => 'A personal item cannot go under a normal expense.']);
        }

        $expenseId = null;
        if (filled($validated['parent_expense_id'] ?? null)) {
            $parent = Expense::where('user_id', $request->user()->id)
                ->whereNull('parent_id')
                ->findOrFail($validated['parent_expense_id']);
            $expenseId = $parent->id;
        }

        $currentAmount = (float) $food->amount;
        $currentGst = (float) $food->gst_amount;
        $newAmount = (float) ($validated['amount'] ?? 0);
        $newGst = (float) ($validated['gst_amount'] ?? 0);

        // The expense this entry auto-created follows the entry instead of capping it
        $ownAutoExpenseId = $food->auto_create_expense ? $food->expense_id : null;
        $keepsOwnAutoExpense = $ownAutoExpenseId !== null && $expenseId === $ownAutoExpenseId;

        if ($expenseId && ! $keepsOwnAutoExpense) {
            $remaining = $parent->remainingAmount();
            if ($food->expense_id === $expenseId) {
                $remaining += $currentAmount + $currentGst;
            }
            if ($newAmount + $newGst > $remaining) {
                return back()->withInput()->withErrors(['parent_expense_id' => 'The food amount exceeds the remaining amount of the selected expense.']);
            }
        }

        DB::transaction(function () use ($food, $validated, $request, $newGst, $book, $expenseId, $keepsOwnAutoExpense, $ownAutoExpenseId): void {
            $food->update([
                'book' => $book,
                'item_name' => $validated['item_name'],
                'category_id' => $validated['category_id'] ?? null,
                'quantity' => max(1, (int) ($validated['quantity'] ?? 1)),
                'amount' => (float) ($validated['amount'] ?? 0),
                'gst_amount' => $newGst,
                'date' => $validated['date'],
                'time' => $validated['time'] ?? $food->time,
                'location' => $validated['location'] ?? null,
                'is_snack' => $request->boolean('is_snack'),
                'expense_id' => $expenseId,
                'auto_create_expense' => $keepsOwnAutoExpense || ($food->auto_create_expense && $food->personal_expense_id !== null),
                'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $food->notes,
            ]);

            if ($ownAutoExpenseId) {
                $this->syncAutoCreatedExpense($ownAutoExpenseId);
            }
            if ($food->personal_expense_id !== null) {
                $this->personalExpenses->sync($food->personal_expense_id);
            }
        });

        return back()->with('success', 'Food/snack item updated.');
    }

    public function destroy(Request $request, FoodEntry $food)
    {
        if ($food->user_id !== auth()->id()) {
            abort(403);
        }

        DB::transaction(function () use ($food): void {
            $ownAutoExpenseId = $food->auto_create_expense ? $food->expense_id : null;
            $food->delete();

            if ($ownAutoExpenseId) {
                $this->syncAutoCreatedExpense($ownAutoExpenseId);
            }
            if ($food->personal_expense_id !== null) {
                $this->personalExpenses->sync($food->personal_expense_id);
            }
        });

        return back()->with('success', 'Food entry deleted.');
    }

    /**
     * Keep an expense that was auto-created from food entries equal to those entries;
     * remove it when none are left so it stops being counted.
     */
    private function syncAutoCreatedExpense(int $expenseId): void
    {
        $expense = Expense::find($expenseId);
        if (! $expense || $expense->is_locked) {
            return;
        }

        $entries = FoodEntry::where('expense_id', $expenseId)->where('auto_create_expense', true)->get();
        if ($entries->isEmpty()) {
            $expense->delete();

            return;
        }

        $expense->update([
            'amount' => round((float) $entries->sum('amount'), 2),
            'gst_amount' => round((float) $entries->sum('gst_amount'), 2),
            'description' => $entries->pluck('item_name')->implode(', '),
            'date' => $entries->min('date'),
        ]);
    }
}
