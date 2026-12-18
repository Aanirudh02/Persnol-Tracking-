<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use App\Models\PlannedEntry;
use App\Models\RecurringMark;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Fills the Add form from an earlier entry: "Duplicate" on a row (?from=id) and "Add again" on a recurring
 * item (?recurring=id), and "Make it real" on a prediction (?planned=id)
 * or an approximate expense (?approx=normal-id). The date is today. Receipt, splits, credit link, change, refund and Settled are
 * not copied (an approximate expense keeps its splits and change), and nothing is saved until the user saves the form.
 */
class EntryCopyService
{
    public function __construct(private RecurringTracker $tracker) {}

    /**
     * Values for x-expense-form, or null when nothing was asked for.
     *
     * @return array<string, mixed>|null
     */
    public function expenseValues(Request $request, string $book): ?array
    {
        $userId = $request->user()->id;
        if ($request->filled('from')) {
            $record = RecurringEntries::modelOf($book)::query()->where('user_id', $userId)->findOrFail($request->integer('from'));

            return [...$this->valuesOf($record), 'select_description' => true];
        }

        if ($request->filled('approx')) {
            return $this->approximateValues($request, $book);
        }

        if ($planned = $this->plannedFrom($request, $book)) {
            return [
                'amount' => $planned->amount,
                'description' => $planned->name,
                'category_id' => $planned->bookCategory()?->id,
                'notes' => $planned->note,
                'date' => $planned->due_on->min(today())->toDateString(),
                ...($book === 'personal' ? ['done_by' => 'Me'] : ['log_fuel' => true]),
            ];
        }

        $mark = $this->markFrom($request, $book);
        if ($mark === null) {
            return null;
        }

        $last = $this->tracker->entriesOf($mark)->last();
        if ($last === null) {
            return [
                'amount' => $mark->usual_amount,
                'description' => $mark->match === RecurringMark::ITEM ? $mark->name : null,
                'category_id' => $mark->bookCategory()?->id,
                ...($book === 'personal' ? ['done_by' => 'Me'] : ['log_fuel' => true]),
            ];
        }

        $records = RecurringEntries::modelOf($book)::query()->whereKey($last['ids'])->orderBy('id')->get();
        $values = $this->valuesOf($records->first());
        if ($records->count() > 1) {
            $values['amount'] = self::money($records->sum('amount'));
            $values['gst_amount'] = self::moneyOrNull($records->sum('gst_amount'));
            $values['payment_method'] = 'Split';
            $values['lines'] = $records->map(fn (Expense $line): array => ['amount' => self::money($line->totalAmount()), 'payment_method' => $line->payment_method])->all();
        }

        return [...$values, 'description' => $this->descriptionFor($mark, $last)];
    }

    /**
     * An unsaved income for the Add income form, or null when nothing was asked for.
     */
    public function income(Request $request): ?Income
    {
        $fields = ['amount', 'category_id', 'source', 'payment_method', 'tally_mode', 'keep_separate', 'description', 'notes'];

        if ($request->filled('from')) {
            return new Income(Income::query()->where('user_id', $request->user()->id)->findOrFail($request->integer('from'))->only($fields));
        }

        if ($planned = $this->plannedFrom($request, 'income')) {
            return new Income(['amount' => $planned->amount, 'description' => $planned->name, 'notes' => $planned->note, 'date' => $planned->due_on->min(today())]);
        }

        $mark = $this->markFrom($request, 'income');
        if ($mark === null) {
            return null;
        }

        $last = $this->tracker->entriesOf($mark)->last();
        if ($last === null) {
            return new Income(['amount' => $mark->usual_amount, 'description' => $mark->name]);
        }

        $record = Income::query()->findOrFail($last['id']);

        return new Income([
            ...$record->only($fields),
            'description' => filled($record->description) ? $this->descriptionFor($mark, $last) : null,
        ]);
    }

    /**
     * An approximate expense made real, in the same list or the other one (then the category is picked again).
     *
     * @return array<string, mixed>
     */
    private function approximateValues(Request $request, string $book): array
    {
        $approximate = app(ApproximateExpenseService::class)->find($request->user()->id, $request->query('approx')) ?? abort(404);
        $isSameBook = ApproximateExpenseService::bookOf($approximate) === $book;

        $values = app(ExpenseFormInput::class)->valuesOf($approximate);
        if ($approximate instanceof Expense) {
            $values['notes'] = $this->notesOf($approximate);
        }

        return [
            ...($isSameBook ? $values : [
                ...array_intersect_key($values, array_flip(['amount', 'gst_amount', 'description', 'payment_method', 'change_received', 'change_method', 'lines', 'notes', 'date', 'time'])),
                ...($book === 'personal' ? ['done_by' => 'Me'] : []),
            ]),
            'select_amount' => true,
            ...($book === 'personal' ? [] : ['log_fuel' => true]),
        ];
    }

    private function plannedFrom(Request $request, string $book): ?PlannedEntry
    {
        return $request->filled('planned')
            ? PlannedEntry::query()->waiting($request->user()->id)->where('book', $book)->findOrFail($request->integer('planned'))
            : null;
    }

    private function markFrom(Request $request, string $book): ?RecurringMark
    {
        return $request->filled('recurring')
            ? RecurringMark::query()->where(['user_id' => $request->user()->id, 'book' => $book])->findOrFail($request->integer('recurring'))
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function valuesOf(Expense|PersonalExpense $record): array
    {
        $isPersonal = $record instanceof PersonalExpense;
        $lines = $isPersonal
            ? $record->paymentLines->map(fn ($line): array => ['amount' => self::money($line->amount), 'payment_method' => $line->payment_method])->all()
            : ($record->hasPaymentBreakdown() && ! $record->isSplit()
                ? collect($record->paymentBreakdownAmounts())->map(fn (float $amount, string $method): array => ['amount' => self::money($amount), 'payment_method' => $method])->values()->all()
                : []);

        return [
            'amount' => $record->amount,
            'gst_amount' => self::moneyOrNull($record->gst_amount),
            'description' => $record->description,
            'category_id' => $record->category_id,
            'payment_method' => $lines !== [] ? 'Split' : trim(explode('+', (string) $record->payment_method)[0]),
            'lines' => $lines,
            'notes' => $this->notesOf($record),
            ...($isPersonal
                ? ['done_by' => $record->done_by ?: 'Me', 'done_to' => $record->done_to, 'people' => self::peopleOf($record), 'my_part' => $record->myPartChoice()]
                // A fuel entry needs its own litres, so it is not added for a copy by itself
                : ['is_voluntary' => $record->is_voluntary, 'log_fuel' => false]),
        ];
    }

    /**
     * Without the lines the app writes itself: they describe the old bill, its split and its credit.
     */
    private function notesOf(Expense|PersonalExpense $record): string
    {
        $notes = Expense::withoutPaymentBreakdown($record->notes);

        return trim((string) preg_replace('/^\s*(?:Total bill:|Linked to (?:Credit|Debt) #)[^\r\n]*(?:\r?\n)?/mi', '', $notes));
    }

    /**
     * The last description, with the month in it moved to this month. When that entry was renamed later,
     * the name of the item is used, so the new entry joins it.
     *
     * @param  array{description: string, key: string, date: CarbonInterface}  $last
     */
    private function descriptionFor(RecurringMark $mark, array $last): string
    {
        if ($mark->match === RecurringMark::ITEM && ! in_array($last['key'], $mark->keys(), true)) {
            return $mark->name;
        }

        return RecurringEntries::withMonthOf($last['description'], $last['date'], today());
    }

    /**
     * The payers of a personal expense, as its form holds them.
     *
     * @return array<int, array{name: string, given: string, change: string, payment_method: string}>
     */
    public static function peopleOf(PersonalExpense $record): array
    {
        return $record->payers->map(fn (PersonalExpensePayer $payer): array => [
            'name' => $payer->name,
            'given' => self::money($payer->amount_given),
            'change' => (float) $payer->change_back > 0 ? self::money($payer->change_back) : '',
            'payment_method' => $payer->payment_method,
        ])->values()->all();
    }

    private static function money(float|string|null $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    private static function moneyOrNull(float|string|null $amount): ?string
    {
        return (float) $amount > 0 ? self::money($amount) : null;
    }
}
