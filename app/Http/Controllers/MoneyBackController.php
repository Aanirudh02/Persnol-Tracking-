<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Income;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Services\MoneyBackService;
use App\Services\OptionsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Money that comes back (Phase 2.5b): given back on an income, refund or paid back on a
 * normal or personal expense, and the "Waiting to be paid back" list.
 */
class MoneyBackController extends Controller
{
    public function __construct(private readonly MoneyBackService $moneyBacks) {}

    /**
     * Normal and personal expenses marked "To be paid back by …" that are still due.
     */
    public function waiting(Request $request): View
    {
        $userId = $request->user()->id;

        $normal = Expense::query()
            ->where('user_id', $userId)
            ->expectingPayBack()
            ->with(['category.parent', 'moneyBacks'])
            ->orderBy('date')
            ->get();

        $personal = PersonalExpense::query()
            ->where('user_id', $userId)
            ->expectingPayBack()
            ->with(['category.parent', 'moneyBacks'])
            ->orderBy('date')
            ->get();

        $rows = $this->waitingRows($normal, 'normal')->merge($this->waitingRows($personal, 'personal'))
            ->sortBy(fn (array $row): string => $row['record']->date->toDateString())
            ->values();

        $waiting = $rows->filter(fn (array $row): bool => $row['still_due'] > 0)->values();
        $settled = $rows->filter(fn (array $row): bool => $row['still_due'] <= 0)->sortByDesc(fn (array $row): string => $row['record']->date->toDateString())->take(20)->values();

        return view('finance.money_back.waiting', [
            'waiting' => $waiting,
            'settled' => $settled,
            'waitingTotal' => round((float) $waiting->sum('still_due'), 2),
            'byPerson' => $waiting->groupBy(fn (array $row): string => $row['record']->pay_back_expected_from)
                ->map(fn (Collection $items): float => round((float) $items->sum('still_due'), 2))
                ->sortDesc(),
            'paymentMethods' => $this->paymentMethods(),
        ]);
    }

    public function storeForIncome(Request $request, Income $income): RedirectResponse
    {
        $this->authorizeOwner($request, $income->user_id);
        $this->moneyBacks->record($income, $this->validated($request));

        return back()->with('success', 'Given back recorded. The income now counts ₹'.number_format($income->netAmount(), 2).'.');
    }

    public function storeForExpense(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeOwner($request, $expense->user_id);
        $moneyBack = $this->moneyBacks->record($expense, $this->validated($request));

        return back()->with('success', $moneyBack->kindLabel().' recorded. Net cost is now ₹'.number_format($expense->netAmount(), 2).'.');
    }

    public function storeForPersonal(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        $this->authorizeOwner($request, $personalExpense->user_id);
        $moneyBack = $this->moneyBacks->record($personalExpense, $this->validated($request));

        return back()->with('success', $moneyBack->kindLabel().' recorded. Net cost is now ₹'.number_format($personalExpense->netAmount(), 2).'.');
    }

    public function destroy(Request $request, MoneyBack $moneyBack): RedirectResponse
    {
        $this->authorizeOwner($request, $moneyBack->user_id);
        $label = $moneyBack->kindLabel();
        $this->moneyBacks->remove($moneyBack);

        return back()->with('success', $label.' removed.');
    }

    public function expectForExpense(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeOwner($request, $expense->user_id);
        [$person, $amount] = $this->validatedExpectation($request);
        $this->moneyBacks->expectPayBack($expense, $person, $amount);

        return back()->with('success', $person ? 'Added to Waiting to be paid back.' : 'Removed from Waiting to be paid back.');
    }

    public function expectForPersonal(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        $this->authorizeOwner($request, $personalExpense->user_id);
        [$person, $amount] = $this->validatedExpectation($request);
        $this->moneyBacks->expectPayBack($personalExpense, $person, $amount);

        return back()->with('success', $person ? 'Added to Waiting to be paid back.' : 'Removed from Waiting to be paid back.');
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return Collection<int, array{record: Expense|PersonalExpense, side: string, expected: float, paid_back: float, still_due: float}>
     */
    private function waitingRows(Collection $records, string $side): Collection
    {
        return $records->map(fn (Expense|PersonalExpense $record): array => [
            'record' => $record,
            'side' => $side,
            'expected' => $record->payBackExpectedAmount(),
            'paid_back' => $record->paidBackTotal(),
            'still_due' => $record->payBackStillDue(),
        ]);
    }

    /**
     * @return array{kind: string, amount: string, payment_method: string, date: string, time: ?string, person: ?string, note: ?string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', array_keys(MoneyBack::KIND_LABELS))],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'string', 'max:50'],
            'date' => ['required', 'date'],
            'time' => ['nullable', 'date_format:H:i'],
            'person' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]) + ['time' => null, 'person' => null, 'note' => null];
    }

    /**
     * @return array{0: ?string, 1: ?float}
     */
    private function validatedExpectation(Request $request): array
    {
        $validated = $request->validate([
            'pay_back_expected_from' => ['nullable', 'string', 'max:150'],
            'pay_back_expected_amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        return [
            $validated['pay_back_expected_from'] ?? null,
            isset($validated['pay_back_expected_amount']) ? (float) $validated['pay_back_expected_amount'] : null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function paymentMethods(): array
    {
        return collect(app(OptionsService::class)->names('payment_method'))
            ->reject(fn (string $method): bool => strtolower($method) === 'split')
            ->values()
            ->all();
    }

    private function authorizeOwner(Request $request, int $ownerId): void
    {
        if ($ownerId !== $request->user()->id) {
            abort(403);
        }
    }
}
