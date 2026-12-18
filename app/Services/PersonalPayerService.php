<?php

namespace App\Services;

use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use App\Models\UserSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * "Several people paid" on a personal expense, and what happens with the user's own part:
 * an adjustment in the register, a normal expense too, or neither.
 *
 * @phpstan-type PayerLine array{name: string, amount_given: float, change_back: float, payment_method: string}
 */
class PersonalPayerService
{
    public const MY_PART_CHOICES = ['none', 'adjustment', 'expense'];

    /**
     * One row decides who paid: Change received and More than one method do not go with it.
     */
    public function dropOtherRows(Request $request): void
    {
        $this->peopleFromChange($request);
        if ($request->boolean('has_people')) {
            $request->merge(['has_change' => 0, 'add_group_expense' => 0, 'change_received' => null, 'change_method' => null, 'payment_method' => null, 'group_expenses' => []]);
        }
    }

    /**
     * Change received with "Somebody added": one person gave the money and got the change, another added a part.
     * That is a bill paid by two people, so it is saved as one.
     */
    private function peopleFromChange(Request $request): void
    {
        if (! $request->boolean('has_change') || $request->boolean('has_people') || blank($request->input('change_added_amount'))) {
            return;
        }
        $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'gst_amount' => ['nullable', 'numeric', 'min:0'],
            'change_received' => ['required', 'numeric', 'gt:0'],
            'change_added_amount' => ['numeric', 'min:0'],
            'change_added_by' => ['required', 'string', 'max:100'],
        ], [
            'change_added_by.required' => 'Pick who added it.',
            'change_received.required' => 'Enter the change you got back, or turn Change received off.',
        ]);

        $added = round((float) $request->input('change_added_amount'), 2);
        if ($added === 0.0) {
            return;
        }
        $giver = trim((string) $request->input('done_by')) ?: PersonalExpensePayer::ME;
        $adder = trim((string) $request->input('change_added_by'));
        $change = round((float) $request->input('change_received'), 2);
        $given = round((float) $request->input('amount') + (float) $request->input('gst_amount', 0) + $change - $added, 2);
        $error = match (true) {
            $request->boolean('add_group_expense') => ['change_added_amount' => 'Use Several people paid, or turn More than one method off.'],
            strcasecmp($giver, $adder) === 0 => ['change_added_by' => 'Pick somebody other than who gave the money.'],
            $change > $given => ['change_received' => 'The change cannot be more than was given.'],
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages($error);
        }

        $method = $request->input('payment_method') ?: 'Cash';
        $request->merge(['has_people' => 1, 'people' => [
            ['name' => $giver, 'given' => $given, 'change' => $change, 'payment_method' => $method],
            ['name' => $adder, 'given' => $added, 'change' => '', 'payment_method' => $method],
        ]]);
    }

    /**
     * The people as entered. Null when the row is off. What they paid must add up to the bill.
     *
     * @return Collection<int, PayerLine>|null
     */
    public function linesFrom(Request $request, float $bill): ?Collection
    {
        if (! $request->boolean('has_people')) {
            return null;
        }

        $request->merge(['people' => collect($request->input('people', []))
            ->filter(fn ($line): bool => is_array($line) && (filled($line['name'] ?? null) || filled($line['given'] ?? null)))
            ->values()->all()]);
        $request->validate([
            'people' => ['required', 'array', 'min:2', 'max:20'],
            'people.*.name' => ['required', 'string', 'max:100'],
            'people.*.given' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'people.*.change' => ['nullable', 'numeric', 'min:0'],
            'people.*.payment_method' => ['required', 'string', 'max:50', 'not_in:Split'],
        ], [
            'people.required' => 'Add at least two people, or turn off "Several people paid".',
            'people.min' => 'Add at least two people, or turn off "Several people paid".',
            'people.*.name.required' => 'Pick who paid.',
            'people.*.given.required' => 'Enter what this person gave.',
        ]);

        $lines = collect($request->input('people'))->map(function (array $line, int $index): array {
            $given = round((float) $line['given'], 2);
            $change = round((float) ($line['change'] ?? 0), 2);
            if ($change > $given) {
                throw ValidationException::withMessages(["people.{$index}.change" => 'The change cannot be more than this person gave.']);
            }

            return ['name' => trim($line['name']), 'amount_given' => $given, 'change_back' => $change, 'payment_method' => $line['payment_method']];
        });

        $paid = round((float) $lines->sum(fn (array $line): float => $line['amount_given'] - $line['change_back']), 2);
        if (abs($paid - $bill) > 0.004) {
            throw ValidationException::withMessages(['people' => 'Given less change is ₹'.number_format($paid, 2).', but the bill is ₹'.number_format($bill, 2).'.']);
        }

        return $lines;
    }

    /**
     * Who paid most is "Done by"; the methods are listed together.
     *
     * @param  Collection<int, PayerLine>  $lines
     * @return array{payment_method: string, change_received: null, change_method: null, done_by: string}
     */
    public function recordFields(Collection $lines): array
    {
        return [
            'payment_method' => mb_substr($lines->pluck('payment_method')->unique()->implode(' + '), 0, 100),
            'change_received' => null,
            'change_method' => null,
            'done_by' => $lines->groupBy('name')->map(fn (Collection $own): float => (float) $own->sum(fn (array $line): float => $line['amount_given'] - $line['change_back']))->sortDesc()->keys()->first(),
        ];
    }

    /**
     * @param  Collection<int, PayerLine>  $lines
     */
    public function save(PersonalExpense $expense, Collection $lines): void
    {
        $expense->payers()->delete();
        $lines->values()->each(fn (array $line, int $position) => $expense->payers()->create([...$line, 'position' => $position]));
        $expense->load('payers');
    }

    /**
     * Files the user's part as chosen. Older forms send only record_as_normal_expense.
     *
     * @return string|null a sentence for the message shown after saving
     */
    public function applyMyPart(Request $request, PersonalExpense $expense, bool $categoryChanged = false): ?string
    {
        if (! $request->has('my_part')) {
            $request->boolean('record_as_normal_expense') ? $expense->syncLinkedNormalExpense($categoryChanged) : $expense->removeLinkedNormalExpense();

            return null;
        }

        $choice = in_array($request->input('my_part'), self::MY_PART_CHOICES, true) ? $request->input('my_part') : 'none';
        if ($choice === 'expense') {
            return $expense->syncLinkedNormalExpense($categoryChanged) ? 'Your part is also a normal expense.' : 'You paid nothing here, so there is no normal expense.';
        }

        $expense->removeLinkedNormalExpense();
        $adjusts = $choice === 'adjustment' && $expense->myPart() > 0;
        $expense->update(['adjusts_register' => $adjusts]);

        return $adjusts ? '₹'.number_format($expense->myPart(), 2).' is an adjustment in your register.' : null;
    }

    /**
     * What the Add form starts with: '' asks when saving.
     */
    public function defaultChoice(int $userId): string
    {
        return match (UserSetting::getFor($userId, UserSetting::MY_PART, 'ask')) {
            'adjustment' => 'adjustment',
            'expense' => 'expense',
            'off' => 'none',
            default => '',
        };
    }
}
