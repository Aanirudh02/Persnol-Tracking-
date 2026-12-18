<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\Friend;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Services\ApproximateExpenseService;
use App\Services\EntryCopyService;
use App\Services\ExpenseFormInput;
use App\Services\OptionsService;
use App\Services\PersonalPayerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The Approximation section: expenses with an amount that is not exact, until the real one is saved. The
 * form and the saving are those of a normal or personal expense; the saved rows are then marked approximate.
 */
class ApproximateExpenseController extends Controller
{
    public function __construct(
        private ApproximateExpenseService $approximates,
        private ExpenseFormInput $formInput,
    ) {}

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $waiting = $this->approximates->waiting($userId);
        $totalOf = fn (string $book): float => round((float) $waiting
            ->filter(fn (Expense|PersonalExpense $expense): bool => ! $expense->is_voluntary && ApproximateExpenseService::bookOf($expense) === $book)
            ->sum(fn (Expense|PersonalExpense $expense): float => $expense->totalAmount()), 2);

        $book = array_key_exists((string) $request->string('book'), ApproximateExpenseService::BOOKS) ? (string) $request->string('book') : null;
        $ofBook = fn (Collection $expenses): Collection => $book === null ? $expenses : $expenses
            ->filter(fn (Expense|PersonalExpense $expense): bool => ApproximateExpenseService::bookOf($expense) === $book)->values();

        return view('finance.approximations.index', [
            'book' => $book,
            'counts' => $waiting->countBy(fn (Expense|PersonalExpense $expense): string => ApproximateExpenseService::bookOf($expense)),
            'waiting' => $ofBook($waiting),
            'done' => $ofBook($this->approximates->madeReal($userId)),
            'normalTotal' => $totalOf('normal'),
            'personalTotal' => $totalOf('personal'),
        ]);
    }

    /**
     * ?approx=normal-12 moves that one to the other list when the form is saved.
     */
    public function create(Request $request, EntryCopyService $copies): View
    {
        $book = $request->query('book') === 'personal' ? 'personal' : 'normal';
        $key = is_string($request->query('approx')) ? $request->query('approx') : null;
        $typed = array_filter($request->only(['amount', 'description', 'date', 'notes']), is_string(...));

        return $this->form($request, $book, null, $key, [
            ...($key !== null ? (array) $copies->expenseValues($request, $book) : ['done_by' => 'Me']),
            ...$typed,
        ]);
    }

    public function edit(Request $request, string $key): View
    {
        $expense = $this->expense($request, $key);

        return $this->form($request, ApproximateExpenseService::bookOf($expense), $expense, $key, $this->formInput->valuesOf($expense));
    }

    public function store(Request $request): RedirectResponse
    {
        $isPersonal = $request->query('book') === 'personal';
        $request->attributes->set('approximate', true);
        $this->dropMyPartWhenIPaidNothing($request);

        $saved = DB::transaction(function () use ($request, $isPersonal): Collection {
            app()->call([app($isPersonal ? PersonalExpenseController::class : ExpenseController::class), 'store']);
            $saved = $request->attributes->get('saved_expenses');
            $this->approximates->mark($saved);

            return $saved;
        });

        $response = $request->boolean('add_another')
            ? redirect()->route('approximations.create', $isPersonal ? ['book' => 'personal'] : [])
            : redirect()->route('approximations.index');

        return $response->with('success', $this->nameOf($saved->first()).' saved as about ₹'.number_format($saved->sum(fn (Expense|PersonalExpense $expense): float => $expense->totalAmount()), 2).'.');
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $expense = $this->expense($request, $key);
        $isPersonal = $expense instanceof PersonalExpense;
        $request->merge(['reason' => 'Approximate expense changed']);
        $this->dropMyPartWhenIPaidNothing($request);

        DB::transaction(function () use ($expense, $isPersonal): void {
            $copy = $isPersonal ? $expense->linkedExpense : null;
            app()->call(
                [app($isPersonal ? PersonalExpenseController::class : ExpenseController::class), 'update'],
                [$isPersonal ? 'personalExpense' : 'expense' => $expense],
            );
            $expense->refresh();
            // A normal copy that is not wanted any more leaves nothing behind in Archived
            if ($copy !== null && $expense->expense_id === null) {
                $this->approximates->delete($copy);
            }
            $this->approximates->mark(collect([$expense]));
        });

        return redirect()->route('approximations.index')->with('success', $this->nameOf($expense).' saved.');
    }

    public function destroy(Request $request, string $key): RedirectResponse
    {
        $expense = $this->expense($request, $key);
        if (($reason = $this->approximates->blockReason($expense)) !== null) {
            return redirect()->route('approximations.index')->with('error', $reason);
        }
        $name = $this->nameOf($expense);
        $this->approximates->delete($expense);

        return redirect()->route('approximations.index')->with('success', $name.' deleted.');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function form(Request $request, string $book, Expense|PersonalExpense|null $expense, ?string $key, array $values): View
    {
        $userId = $request->user()->id;
        $isPersonal = $book === 'personal';

        return view('finance.approximations.form', [
            'book' => $book,
            'expense' => $expense,
            'key' => $key,
            'values' => $this->formInput->oldValues() ?? $values,
            'categories' => ($isPersonal ? PersonalExpenseCategory::class : ExpenseCategory::class)::query()->selectableFor($userId)->get(),
            'paymentMethods' => app(OptionsService::class)->names('payment_method'),
            'friends' => $isPersonal ? collect() : Friend::query()->listedFor($userId, array_column($values['payers'] ?? [], 'friend_id'))->get(),
            'familyMembers' => $isPersonal ? FamilyMember::query()->where('user_id', $userId)->orderBy('name')->get() : collect(),
            'myPartDefault' => $isPersonal ? app(PersonalPayerService::class)->defaultChoice($userId) : '',
        ]);
    }

    /**
     * Paid by somebody else alone: there is nothing of mine to count.
     */
    private function dropMyPartWhenIPaidNothing(Request $request): void
    {
        if (! $request->boolean('has_people') && ! in_array($request->input('done_by', 'Me'), ['Me', '', null], true)) {
            $request->merge(['my_part' => 'none']);
        }
    }

    private function expense(Request $request, string $key): Expense|PersonalExpense
    {
        return $this->approximates->find($request->user()->id, $key) ?? abort(404);
    }

    private function nameOf(Expense|PersonalExpense $expense): string
    {
        return $expense->description ?: ($expense->category?->name ?? 'Expense');
    }
}
