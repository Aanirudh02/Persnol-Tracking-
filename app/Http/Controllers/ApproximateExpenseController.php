<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Services\ApproximateExpenseService;
use App\Services\OptionsService;
use App\Services\PersonalPayerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Approximation section: expenses with an amount that is not exact, until the real one is saved.
 */
class ApproximateExpenseController extends Controller
{
    public function __construct(private ApproximateExpenseService $approximates) {}

    public function index(Request $request, OptionsService $options, PersonalPayerService $payers): View
    {
        $userId = $request->user()->id;
        $waiting = $this->approximates->waiting($userId);
        $totalOf = fn (string $book): float => round((float) $waiting->filter(fn ($expense): bool => ApproximateExpenseService::bookOf($expense) === $book)->sum->totalAmount(), 2);

        return view('finance.approximations.index', [
            'waiting' => $waiting,
            'done' => $this->approximates->madeReal($userId),
            'normalTotal' => $totalOf('normal'),
            'personalTotal' => $totalOf('personal'),
            'categories' => ExpenseCategory::query()->selectableFor($userId)->get(),
            'personalCategories' => PersonalExpenseCategory::query()->selectableFor($userId)->get(),
            'paymentMethods' => collect($options->names('payment_method'))->reject(fn (string $name): bool => strcasecmp($name, 'Split') === 0)->values(),
            'familyMembers' => FamilyMember::query()->where('user_id', $userId)->orderBy('name')->pluck('name'),
            'myPartDefault' => $payers->defaultChoice($userId) ?: 'adjustment',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $expense = $this->approximates->save($request->user()->id, $data['book'], $data);

        return redirect()->route('approximations.index')->with('success', $expense->description.' saved as about ₹'.number_format($expense->totalAmount(), 2).'.');
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $data = $this->validated($request);
        $expense = $this->approximates->save($request->user()->id, $data['book'], $data, $this->expense($request, $key));

        return redirect()->route('approximations.index')->with('success', $expense->description.' saved.');
    }

    public function destroy(Request $request, string $key): RedirectResponse
    {
        $expense = $this->expense($request, $key);
        $this->approximates->delete($expense);

        return redirect()->route('approximations.index')->with('success', $expense->description.' deleted.');
    }

    private function expense(Request $request, string $key): Expense|PersonalExpense
    {
        return $this->approximates->find($request->user()->id, $key) ?? abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $userId = $request->user()->id;
        $validated = $request->validate([
            'book' => ['required', Rule::in(array_keys(ApproximateExpenseService::BOOKS))],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:50', 'not_in:Split'],
            'category_id' => ['nullable', 'required_if:book,normal', Rule::in(ExpenseCategory::query()->selectableFor($userId)->pluck('id'))],
            'personal_category_id' => ['nullable', 'required_if:book,personal', Rule::in(PersonalExpenseCategory::query()->selectableFor($userId)->pluck('id'))],
            'done_by' => ['nullable', 'string', 'max:100'],
            'my_part' => ['nullable', Rule::in(PersonalPayerService::MY_PART_CHOICES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Enter a name.',
            'amount.required' => 'Enter about how much it was.',
            'category_id.required_if' => 'Pick a category.',
            'personal_category_id.required_if' => 'Pick a category.',
        ]);

        return [
            ...$validated,
            'category_id' => $validated['book'] === 'personal' ? $validated['personal_category_id'] : $validated['category_id'],
            'done_by' => $validated['done_by'] ?? null,
            'my_part' => $validated['my_part'] ?? 'none',
            'notes' => $validated['notes'] ?? null,
        ];
    }
}
