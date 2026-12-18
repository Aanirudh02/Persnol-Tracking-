<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Input rules shared by the compact Add / Edit expense and personal expense forms (UI redesign part 2).
 *
 * The form sends each option row's state as 0/1 (has_gst, has_change, has_payers, add_group_expense, has_people).
 * A row that is off is never saved: its fields are dropped here even if the browser sent them.
 * Forms that do not send these flags (bulk add, quick add, older screens) are left as they were.
 */
class ExpenseFormInput
{
    /**
     * @var array<string, list<string>>
     */
    private const ROW_FIELDS = [
        'has_gst' => ['gst_amount'],
        'has_change' => ['change_received', 'change_method', 'change_added_amount', 'change_added_by'],
        'has_payers' => [
            'splits', 'split_my_share', 'split_paid_by_me_amount', 'record_as_combination',
            'split_with_friend_id', 'split_friend_share', 'split_paid_by_type',
            'split_paid_by_friend_amount', 'split_friend_payment_method',
        ],
        'add_group_expense' => ['group_expenses'],
        'has_people' => ['people'],
    ];

    public function __construct(private CategoryTreeService $tree) {}

    /**
     * Drop the fields of every row the form sent as off, and keep "Split" and
     * "Pay with more than one method" as one switch.
     */
    public function dropOffRows(Request $request): void
    {
        foreach (self::ROW_FIELDS as $flag => $fields) {
            if ($request->has($flag) && ! $request->boolean($flag)) {
                foreach ($fields as $field) {
                    $request->request->remove($field);
                }
            }
        }

        if ($request->has('add_group_expense') && ! $request->boolean('add_group_expense') && $request->input('payment_method') === 'Split') {
            throw ValidationException::withMessages([
                'payment_method' => 'Split means paying with more than one method: turn that row on, or pick how you paid.',
            ]);
        }
    }

    /**
     * A friend who paid together with me gave more and got change back: what they really paid is counted, and a
     * note says what was given. What was typed is kept beside it for a form sent back with errors.
     */
    public function takeOffFriendChange(Request $request): void
    {
        $notes = [];
        $splits = collect((array) $request->input('splits', []))->map(function (mixed $split, int|string $index) use (&$notes, $request): mixed {
            if (! is_array($split)) {
                return $split;
            }
            unset($split['given']);
            $change = $split['change_back'] ?? null;
            if (blank($change)) {
                return $split;
            }
            $given = $split['paid_by_friend_amount'] ?? null;
            if (! is_numeric($change) || ! is_numeric($given) || (float) $change < 0 || (float) $change > (float) $given) {
                throw ValidationException::withMessages(["splits.{$index}.change_back" => 'The change cannot be more than this person gave.']);
            }
            if ((float) $change === 0.0) {
                return $split;
            }
            $friendId = $split['friend_id'] ?? null;
            $name = is_numeric($friendId)
                ? Friend::query()->where('user_id', $request->user()->id)->find((int) $friendId)?->name
                : ($split['one_time_name'] ?? null);
            $notes[] = ($name ?: 'Friend').' gave ₹'.number_format((float) $given, 2).', change back ₹'.number_format((float) $change, 2).'.';

            return [...$split, 'given' => $given, 'paid_by_friend_amount' => round((float) $given - (float) $change, 2)];
        });

        if ($notes !== []) {
            $request->merge([
                'splits' => $splits->all(),
                'typed_notes' => (string) $request->input('notes'),
                'notes' => trim($request->input('notes').PHP_EOL.implode(PHP_EOL, $notes)),
            ]);
        }
    }

    /**
     * What the form held when the server sent it back with errors, in the shape the form fills
     * itself from (resources/js/expense-form.js reset()). Null when nothing was sent back.
     *
     * @return array<string, mixed>|null
     */
    public function oldValues(): ?array
    {
        if (! session()->hasOldInput()) {
            return null;
        }

        $old = fn (string $key, mixed $default = null): mixed => old($key, $default);

        return [
            'amount' => $old('amount'),
            'gst_amount' => $old('has_gst') ? $old('gst_amount') : null,
            'description' => $old('description'),
            'category_id' => $old('category_id'),
            'new_subcategory' => $old('new_subcategory'),
            'payment_method' => $old('payment_method'),
            'change_received' => $old('has_change') ? $old('change_received') : null,
            'change_method' => $old('change_method'),
            'change_added_amount' => $old('change_added_amount'),
            'change_added_by' => $old('change_added_by'),
            'change_kept_by' => $old('change_kept_by'),
            'change_is_income' => (bool) $old('change_is_income'),
            'lines' => $old('add_group_expense') ? array_values((array) $old('group_expenses', [])) : [],
            'payers' => $old('has_payers') ? collect((array) $old('splits', []))->values()
                ->map(fn (mixed $split): mixed => is_array($split) ? [...$split, 'paid_by_friend_amount' => $split['given'] ?? $split['paid_by_friend_amount'] ?? null] : $split)->all() : [],
            'my_share' => $old('split_my_share'),
            'my_paid' => $old('split_paid_by_me_amount'),
            'date' => $old('date'),
            'time' => $old('time'),
            'notes' => $old('typed_notes') ?? $old('notes'),
            'parent_id' => $old('parent_id'),
            'is_voluntary' => (bool) $old('is_voluntary'),
            'is_unlogged' => (bool) $old('is_unlogged'),
            'record_as_normal_expense' => (bool) $old('record_as_normal_expense'),
            'people' => $old('has_people') ? array_values((array) $old('people', [])) : [],
            'my_part' => $old('my_part'),
            'done_by' => $old('done_by'),
            'done_to' => $old('done_to'),
            'log_fuel' => (bool) $old('log_fuel'),
        ];
    }

    /**
     * A saved expense as the form holds it, for the Edit pages and for making an approximate one real.
     *
     * @return array<string, mixed>
     */
    public function valuesOf(Expense|PersonalExpense $expense): array
    {
        return $expense instanceof PersonalExpense ? $this->personalValues($expense) : $this->normalValues($expense);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalValues(Expense $expense): array
    {
        $splits = $expense->friendSplits->isNotEmpty() ? $expense->friendSplits : ($expense->friendSplit ? collect([$expense->friendSplit]) : collect());
        $bill = $expense->originalBillTotal();
        $payers = $splits->map(fn ($split): array => [
            'friend_id' => $split->friend_id,
            'friend_share' => $split->friend_share,
            'paid_by_friend_amount' => $split->paid_by_friend_amount,
            'payment_method' => $split->payment_method,
        ])->values()->all();
        if ($payers === [] && ($expense->split_with_friend_id || $expense->paid_by_friend_id)) {
            $payers = [[
                'friend_id' => $expense->split_with_friend_id ?: $expense->paid_by_friend_id,
                'friend_share' => $expense->split_friend_share,
                'paid_by_friend_amount' => $expense->paid_by_type === 'friend' ? ($bill ?: $expense->amount) : 0,
                'payment_method' => null,
            ]];
        }
        // A breakdown line shows what was given; its change comes back off it
        $lines = $expense->hasPaymentBreakdown()
            ? collect($expense->paymentBreakdownAmounts())->map(function ($amount, $method) use ($expense): array {
                $change = $expense->changeReceived() > 0 && $expense->changeBackMethod() === $method ? $expense->changeReceived() : null;

                return ['amount' => $change ? $amount + $change : $amount, 'payment_method' => $method, 'change' => $change];
            })->values()->all()
            : [];
        $firstSplit = $splits->first();

        return [
            'amount' => $bill,
            'gst_amount' => (float) $expense->gst_amount > 0 ? $expense->gst_amount : null,
            'description' => $expense->description,
            'category_id' => $expense->category_id,
            'payment_method' => $expense->payment_method,
            'change_received' => $lines === [] ? $expense->change_received : null,
            'change_method' => $expense->change_method,
            'lines' => $lines,
            'payers' => $payers,
            'my_share' => $expense->split_my_share ?? $firstSplit?->my_share,
            'my_paid' => $firstSplit?->paid_by_me_amount > 0
                ? $firstSplit->paid_by_me_amount
                : ($expense->isCombinationPayment() ? $expense->amount : ($expense->paid_by_type === 'me' ? $expense->totalAmount() : 0)),
            'date' => $expense->date->toDateString(),
            'time' => $expense->time ? substr($expense->time, 0, 5) : null,
            'notes' => Expense::withoutPaymentBreakdown($expense->notes),
            'is_voluntary' => (bool) $expense->is_voluntary,
            'is_unlogged' => (bool) $expense->is_unlogged,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function personalValues(PersonalExpense $expense): array
    {
        $money = fn (float $amount): string => number_format($amount, 2, '.', '');
        // A line shows what was given: what it really paid plus the change that came back on it
        $lines = $expense->paymentLines->map(fn ($line): array => [
            'amount' => $money((float) $line->amount + (float) $line->change_received),
            'payment_method' => $line->payment_method,
            'change' => (float) $line->change_received > 0 ? $money((float) $line->change_received) : '',
        ])->values()->all();

        return [
            'amount' => $expense->amount,
            'gst_amount' => (float) $expense->gst_amount > 0 ? $money((float) $expense->gst_amount) : null,
            'description' => $expense->description ?? '',
            'category_id' => $expense->category_id ?? '',
            'payment_method' => $lines !== [] ? 'Split' : $expense->payment_method,
            'change_received' => $lines !== [] ? null : $expense->change_received,
            'change_method' => $expense->change_method ?? '',
            'lines' => $lines,
            'date' => $expense->date?->toDateString(),
            'time' => $expense->time ? substr($expense->time, 0, 5) : null,
            'notes' => $expense->notes ?? '',
            'done_by' => $expense->done_by ?: 'Me',
            'done_to' => $expense->done_to ?? '',
            'people' => EntryCopyService::peopleOf($expense),
            'my_part' => $expense->myPartChoice(),
        ];
    }

    /**
     * Petrol, fuel or diesel, as the main category or a subcategory of one.
     */
    public function isFuelCategory(?ExpenseCategory $category): bool
    {
        if ($category === null) {
            return false;
        }

        return preg_match('/petrol|fuel|diesel/i', $category->name.' '.($category->parent?->name ?? '')) === 1;
    }

    /**
     * The subcategory typed with "+ Add subcategory" in the form, created now (on save) under the
     * chosen main category. A subcategory with that name already under it is reused.
     */
    public function subcategoryFor(string $type, int $mainId, string $name, int $userId): ExpenseCategory|PersonalExpenseCategory
    {
        $name = trim($name);
        $class = $this->tree->modelClass($type);
        $visible = fn ($query) => $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId));

        /** @var ExpenseCategory|PersonalExpenseCategory|null $main */
        $main = $class::query()->where($visible)->whereKey($mainId)->first();

        if ($main === null || $main->parent_id !== null || $main->is_archived || $this->tree->isProtected($main) || mb_strlen($name) > 80 || $name === '') {
            throw ValidationException::withMessages([
                'new_subcategory' => $main && $this->tree->isProtected($main)
                    ? "{$main->name} cannot have subcategories."
                    : 'Pick a main category for the new subcategory (up to 80 characters).',
            ]);
        }

        $existing = $class::query()->where($visible)->where('parent_id', $main->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return $existing->mergeTarget();
        }

        $merged = $class::query()->where($visible)->whereNotNull('merged_into_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($merged) {
            return $merged->mergeTarget();
        }

        // Normal category names are unique across the list; personal ones among siblings
        if ($type === 'expense' && $class::query()->where($visible)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages([
                'new_subcategory' => "A category called \"{$name}\" already exists. Pick it from the list.",
            ]);
        }

        return $class::query()->create([
            'user_id' => $userId,
            'parent_id' => $main->id,
            'name' => $name,
            'color' => $this->tree->shade($main->color ?? '#6366f1', $main->children()->count()),
            'color_link' => 'shade',
            'icon' => $main->icon,
        ]);
    }
}
