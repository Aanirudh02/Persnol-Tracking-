<?php

namespace App\Models\Concerns;

use App\Models\Expense;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\RecurringMark;
use App\Services\RecurringEntries;

/**
 * Links an entry to the recurring item its description belongs to, so it stays with that item when the
 * description is changed later.
 */
trait JoinsRecurring
{
    protected static function bootJoinsRecurring(): void
    {
        static::saving(function (Expense|PersonalExpense|Income $record): void {
            // An entry filed from a credit or debt is not part of a recurring item
            if ($record->credit_debt_id !== null || ($record->exists && ! $record->isDirty(['description', 'source']))) {
                return;
            }

            $before = $record->exists ? RecurringEntries::keyOf($record->getOriginal('description') ?: $record->getOriginal('source')) : '';
            $now = RecurringEntries::keyOf(RecurringEntries::nameOf($record));
            if ($before === $now) {
                return;
            }

            $book = array_search($record::class, array_map(RecurringEntries::modelOf(...), array_combine(RecurringMark::BOOKS, RecurringMark::BOOKS)), true);
            $marks = RecurringMark::query()
                ->where(['user_id' => $record->user_id, 'book' => $book, 'match' => RecurringMark::ITEM])
                ->whereIn('status', [RecurringMark::TRACKED, RecurringMark::STOPPED])
                ->get();
            $itemOf = fn (string $key): ?RecurringMark => $key === '' ? null : $marks->first(fn (RecurringMark $mark): bool => in_array($key, $mark->keys(), true));

            $record->recurring_mark_id = $itemOf($now)->id ?? $record->recurring_mark_id ?? $itemOf($before)?->id;
        });
    }
}
