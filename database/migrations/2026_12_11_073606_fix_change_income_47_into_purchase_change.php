<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2.5b one-time fix: the 7 Dec 2026 purchase "Note and pen for college" (group #16:
 * UPI ₹30 = expense #184, Cash ₹300 = expense #185) got ₹50 change back, saved as income #47.
 * Change is not income, so:
 * - expense #185 becomes Cash: gave ₹300, change ₹50 → cost ₹250 (the group totals ₹280);
 * - income #47 is removed (soft delete), with its tallies;
 * - the Cash register closing is unchanged (−₹300 + ₹50 before, −₹250 after).
 *
 * Safety: runs only when every row still has exactly the expected values, so it does
 * nothing on any other database. It is backed up to audit_logs in the same shape as
 * Settings → Fix old entries, where it can be undone; `down()` undoes it too.
 */
return new class extends Migration
{
    private const INCOME_ID = 47;

    private const EXPENSE_ID = 185;

    private const GROUP_ID = 16;

    private const DATE = '2026-12-07';

    private const CHANGE = 50.0;

    private const GAVE = 300.0;

    private const REASON = 'One-time fix: income #47 "Change" ₹50.00 (7 Dec 2026) became change on expense #185 "Note and pen for college": Cash gave ₹300.00, change ₹50.00 → cost ₹250.00.';

    public function up(): void
    {
        $income = DB::table('incomes')
            ->where('id', self::INCOME_ID)
            ->whereNull('deleted_at')
            ->whereDate('date', self::DATE)
            ->where('payment_method', 'Cash')
            ->first();

        $expense = DB::table('expenses')
            ->where('id', self::EXPENSE_ID)
            ->whereNull('deleted_at')
            ->whereDate('date', self::DATE)
            ->where('payment_method', 'Cash')
            ->where('expense_group_id', self::GROUP_ID)
            ->whereNull('change_received')
            ->first();

        if (! $income || ! $expense
            || (int) $income->user_id !== (int) $expense->user_id
            || abs((float) $income->amount - self::CHANGE) >= 0.01
            || abs((float) $expense->amount - self::GAVE) >= 0.01) {
            Log::info('Data fix #47 skipped: rows not found with the expected values.');

            return;
        }

        DB::transaction(function () use ($income, $expense): void {
            $tallies = DB::table('income_expense_tallies')->where('income_id', $income->id)->get();
            $cost = round(self::GAVE - self::CHANGE, 2);

            DB::table('expenses')->where('id', $expense->id)->update([
                'amount' => $cost,
                'change_received' => self::CHANGE,
                'change_method' => null,
                'updated_at' => now(),
            ]);
            DB::table('income_expense_tallies')->where('income_id', $income->id)->delete();
            DB::table('incomes')->where('id', $income->id)->update(['deleted_at' => now()]);

            AuditLog::query()->create([
                'user_id' => $income->user_id,
                'module' => 'old_entry_fix',
                'record_id' => $income->id,
                'action' => 'data_fix',
                'old_values' => [
                    'mode' => 'change',
                    'income_id' => $income->id,
                    'expense_id' => $expense->id,
                    'expense' => ['amount' => self::GAVE, 'change_received' => null, 'change_method' => null],
                    'tallies' => $tallies->map(fn (object $tally): array => [
                        'user_id' => $tally->user_id,
                        'income_id' => $tally->income_id,
                        'expense_id' => $tally->expense_id,
                        'allocated_amount' => $tally->allocated_amount,
                        'notes' => $tally->notes,
                    ])->all(),
                ],
                'new_values' => [
                    'money_back_id' => null,
                    'expense' => ['amount' => $cost, 'change_received' => self::CHANGE, 'change_method' => null],
                ],
                'reason' => self::REASON,
            ]);

            $expenseTallied = (float) DB::table('income_expense_tallies')->where('expense_id', $expense->id)->sum('allocated_amount');
            if ($expenseTallied > $cost + 0.005) {
                Log::warning('Data fix #47: expense #185 is tallied above its new cost.', ['tallied' => $expenseTallied, 'cost' => $cost]);
            }
        });
    }

    /**
     * Put income #47 and expense #185 back, unless the fix was already undone or #185 was edited since.
     */
    public function down(): void
    {
        $backup = AuditLog::query()
            ->where('module', 'old_entry_fix')
            ->where('action', 'data_fix')
            ->where('record_id', self::INCOME_ID)
            ->where('reason', self::REASON)
            ->latest('id')
            ->first();

        if (! $backup || ! empty($backup->new_values['undone_at'])) {
            return;
        }

        DB::transaction(function () use ($backup): void {
            $old = $backup->old_values;
            $reverted = DB::table('expenses')
                ->where('id', $old['expense_id'])
                ->where('amount', $backup->new_values['expense']['amount'])
                ->where('change_received', self::CHANGE)
                ->update([...$old['expense'], 'updated_at' => now()]);

            if ($reverted === 1) {
                DB::table('incomes')->where('id', $old['income_id'])->update(['deleted_at' => null]);
                foreach ($old['tallies'] as $tally) {
                    DB::table('income_expense_tallies')->insert([...$tally, 'created_at' => now(), 'updated_at' => now()]);
                }
                $backup->delete();
            }
        });
    }
};
