<?php

namespace App\Services;

use App\Models\EntryPayment;
use App\Models\Expense;
use App\Models\Friend;
use App\Models\FriendSplit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payers of an expense who are not saved friends. They are kept in `friends` with is_one_time on, so
 * splits, balances and settlements work for them too.
 */
class OneTimePersonService
{
    /** friend_id the form sends for a person who is added together with the expense. */
    public const NEW_PERSON = 'new';

    /**
     * Run a save whose payers may include new one-time people. They are created in the same transaction,
     * so a refused or failed save leaves nobody behind.
     *
     * @param  Closure(): RedirectResponse  $save
     */
    public function during(Request $request, Closure $save): RedirectResponse
    {
        $splits = (array) $request->input('splits', []);
        $newRows = array_filter($splits, fn ($split): bool => is_array($split) && ($split['friend_id'] ?? null) === self::NEW_PERSON);

        if ($newRows === [] || ($request->has('has_payers') && ! $request->boolean('has_payers'))) {
            return $save();
        }

        $errors = [];
        foreach ($newRows as $index => $row) {
            $name = trim((string) ($row['one_time_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) {
                $errors["splits.{$index}.one_time_name"] = $name === '' ? 'Enter the name of the person.' : 'Use up to 100 letters for the name.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            return DB::transaction(function () use ($request, $save, $splits, $newRows): RedirectResponse {
                foreach ($newRows as $index => $row) {
                    $splits[$index]['friend_id'] = Friend::create([
                        'user_id' => $request->user()->id,
                        'name' => trim((string) $row['one_time_name']),
                        'role' => 'Friend',
                        'is_one_time' => true,
                    ])->id;
                }
                $request->merge(['splits' => $splits]);

                return $save();
            });
        } catch (ValidationException $exception) {
            // The form comes back with the typed name, not with the id of a person that was not saved
            $request->merge(['splits' => $splits]);

            throw $exception;
        }
    }

    /**
     * "Already paid me": the payer gave me their part on the spot, so their split starts settled.
     *
     * @param  array<int|string, mixed>  $splits
     */
    public function recordAlreadyPaid(Expense $expense, array $splits): void
    {
        foreach ($splits as $row) {
            if (! is_array($row) || empty($row['settled'])) {
                continue;
            }

            $split = FriendSplit::query()->with('payments')
                ->where('expense_id', $expense->id)
                ->where('friend_id', (int) ($row['friend_id'] ?? 0))
                ->first();

            if ($split && $split->owedSign() > 0 && $split->remaining() > 0) {
                $split->payments()->create([
                    'user_id' => $expense->user_id,
                    'direction' => EntryPayment::FRIEND_PAID,
                    'amount' => $split->remaining(),
                    'paid_on' => $expense->date->toDateString(),
                    'payment_method' => $split->payment_method,
                    'notes' => 'Paid when the bill was split',
                    'in_register' => false,
                ]);
            }
        }
    }
}
