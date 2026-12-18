<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delete, archive and restore of normal and personal expenses, used by the single and the bulk actions.
 *
 * The first delete keeps the record in Archived / Historical (soft delete). Deleting an archived or
 * already deleted record removes it for good. A personal expense takes its normal copy with it.
 */
class ExpenseDeletionService
{
    public function __construct(
        private FinanceService $financeService,
        private FinanceLinkService $linkService,
        private CreditDebtUnlinkService $unlinkService,
        private ExpenseGroupingService $groups,
    ) {}

    public function isPermanent(Expense|PersonalExpense $record, bool $asked = false): bool
    {
        return $asked || $record->is_archived || $record->trashed();
    }

    /**
     * Why the record may not be deleted, or null. A credit/debt link is not a reason here:
     * a single delete asks what to do with it (bulk delete skips it, see isLinked()).
     *
     * @return array{short: string, message: string}|null
     */
    public function blockReason(Expense|PersonalExpense $record): ?array
    {
        // Same rule as editing: locked / out-of-window expenses can't be removed either
        if (! $record->trashed() && ! $record->is_archived && ! $this->financeService->canEdit('expense', $record)) {
            return ['short' => 'Locked', 'message' => '🔒 This expense is locked and cannot be deleted.'];
        }

        if ($record instanceof Expense) {
            return $this->contentBlock($record);
        }

        $copy = $this->copyOf($record);
        if ($copy === null) {
            return null;
        }

        if (! $record->is_archived && ! $record->trashed() && ! $copy->trashed() && ! $copy->is_archived && ! $this->financeService->canEdit('expense', $copy)) {
            return ['short' => 'Its normal copy is locked', 'message' => '🔒 The normal expense recorded for this one is locked, so it cannot be deleted.'];
        }

        $block = $this->contentBlock($copy);

        return $block === null ? null : [
            'short' => 'Normal copy: '.lcfirst($block['short']),
            'message' => 'The normal expense recorded for this one cannot be deleted. '.$block['message'],
        ];
    }

    /**
     * What is attached to it and would be lost, whether it is locked or not.
     */
    public function attachedReason(Expense|PersonalExpense $record): ?string
    {
        $normal = $record instanceof Expense ? $record : $this->copyOf($record);

        return $normal === null ? null : ($this->contentBlock($normal)['message'] ?? null);
    }

    /**
     * Whether the record, or its normal copy, is linked to a credit or debt.
     */
    public function isLinked(Expense|PersonalExpense $record): bool
    {
        $linked = fn (Expense|PersonalExpense $item): bool => $item->creditDebt !== null || $item->creditDebtPayments()->exists();

        if ($linked($record)) {
            return true;
        }

        $copy = $record instanceof PersonalExpense ? $this->copyOf($record) : null;

        return $copy !== null && $linked($copy);
    }

    /**
     * Delete the record. Call dissolveSmallGroups() with the returned groups once everything is deleted.
     *
     * @return Collection<int, ExpenseGroup|PersonalExpenseGroup>
     */
    public function delete(Expense|PersonalExpense $record, ?string $linkAction, bool $permanent): Collection
    {
        return DB::transaction(function () use ($record, $linkAction, $permanent): Collection {
            if ($record instanceof Expense) {
                return $this->deleteNormal($record, $linkAction, $permanent);
            }

            $groups = collect([$record->personalExpenseGroup]);
            $this->unlinkService->beforeRecordDeleted($record, $linkAction, $permanent);

            $copy = $this->copyOf($record);
            if ($copy !== null && ($permanent || ! $copy->trashed())) {
                $groups = $groups->concat($this->deleteNormal($copy, null, $permanent));
            }

            AuditService::log(
                module: 'personal_expense',
                recordId: $record->id,
                action: 'deleted',
                oldValues: $record->attributesToArray(),
                reason: $permanent ? 'Permanently deleted by user' : 'Deleted by user'
            );

            $permanent ? $record->forceDelete() : $record->delete();

            return $groups->filter()->values();
        });
    }

    /**
     * @param  Collection<int, ExpenseGroup|PersonalExpenseGroup>  $groups
     * @return int how many groups were removed
     */
    public function dissolveSmallGroups(Collection $groups): int
    {
        return $groups->unique(fn ($group): string => $group::class.':'.$group->id)
            ->filter(fn ($group): bool => $this->groups->dissolveIfTooSmall($group))
            ->count();
    }

    public function archive(Expense|PersonalExpense $record): void
    {
        DB::transaction(function () use ($record): void {
            $this->bringBack($record);
            $record->update(['is_archived' => true]);
        });
    }

    public function restore(Expense|PersonalExpense $record): void
    {
        DB::transaction(function () use ($record): void {
            $this->bringBack($record);
            $record->update(['is_archived' => false]);
        });
    }

    /**
     * Undo a delete (not the archive flag), with the normal copy that was deleted along with it.
     */
    private function bringBack(Expense|PersonalExpense $record): void
    {
        if (! $record->trashed()) {
            return;
        }

        if ($record instanceof Expense) {
            $this->bringBackNormal($record);

            return;
        }

        $deletedAt = $record->deleted_at;
        $copy = $this->copyOf($record);
        $record->restore();

        // Only a copy that went with this delete: one removed on its own earlier stays removed
        if ($copy !== null && $copy->trashed() && abs($copy->deleted_at->diffInSeconds($deletedAt)) <= 10) {
            $this->bringBackNormal($copy);
        }
    }

    /**
     * Deleting removed the friend split, so a restored split expense would drop out of friend
     * balances. Rebuild it from the split fields kept on the row.
     */
    private function bringBackNormal(Expense $expense): void
    {
        $expense->restore();

        if ($expense->split_with_friend_id || $expense->paid_by_friend_id) {
            $this->linkService->syncExpenseFriendLink($expense);
        }
    }

    /**
     * @return Collection<int, ExpenseGroup>
     */
    private function deleteNormal(Expense $expense, ?string $linkAction, bool $permanent): Collection
    {
        $group = $expense->expenseGroup;
        $this->unlinkService->beforeRecordDeleted($expense, $linkAction, $permanent);

        // Gracefully disassociate petrol log if linked
        if ($expense->fuelEntry()->exists()) {
            $expense->fuelEntry()->update(['expense_id' => null]);
        }

        $this->linkService->removeExpenseFriendLink($expense);

        // Income tallies against a deleted expense would keep inflating "tallied" totals
        $expense->incomeTallies()->delete();

        AuditService::log(
            module: 'expense',
            recordId: $expense->id,
            action: 'deleted',
            oldValues: $expense->toArray(),
            reason: 'Deleted by user'
        );

        if ($permanent) {
            // Money back recorded on a personal expense stays with it when only its copy goes
            MoneyBack::query()->where('expense_id', $expense->id)->whereNotNull('personal_expense_id')->update(['expense_id' => null]);
            $expense->forceDelete();
        } else {
            $expense->delete();
        }

        return collect([$group])->filter()->values();
    }

    /**
     * @return array{short: string, message: string}|null
     */
    private function contentBlock(Expense $expense): ?array
    {
        if ($expense->subItems()->exists() || $expense->foodEntries()->exists()) {
            return ['short' => 'Has sub-items or food entries', 'message' => 'Cannot delete expense with linked sub-items or food entries.'];
        }

        $paidSplit = $expense->friendSplits()->whereHas('payments')->with('friend')->first();
        if ($paidSplit === null) {
            return null;
        }

        $name = $paidSplit->friend?->name ?? 'a friend';

        return [
            'short' => 'Has split payments from '.$name,
            'message' => 'This expense has split payments from '.$name.'. Delete those payments on the '.$name.' page first.',
        ];
    }

    private function copyOf(PersonalExpense $personalExpense): ?Expense
    {
        return $personalExpense->expense_id ? Expense::withTrashed()->find($personalExpense->expense_id) : null;
    }
}
