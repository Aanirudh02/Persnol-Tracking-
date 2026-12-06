<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saved statement totals counted closed and archived items, while the Expenses page leaves
 * them out (Personal Expenses page: archived only). The saved total is recounted with the
 * same rule, so the Statements list matches the statement page and the expense pages.
 *
 * Safety: only `expense_statements.total_amount` changes, and only where the recount differs.
 * No expense row is touched. Each old total is backed up to audit_logs first, and `down()`
 * puts it back.
 */
return new class extends Migration
{
    private const BACKUP_REASON = 'Data fix: statement total recounted without closed/archived items';

    public function up(): void
    {
        DB::table('expense_statements')->whereNotNull('custom_expense_ids')->orderBy('id')->get()
            ->each(function (object $statement): void {
                $ids = array_map('intval', json_decode((string) $statement->custom_expense_ids, true) ?: []);
                if ($ids === []) {
                    return;
                }

                $isNormal = $statement->type === 'normal';
                $query = DB::table($isNormal ? 'expenses' : 'personal_expenses')
                    ->where('user_id', $statement->user_id)
                    ->whereIn('id', $ids)
                    ->where('is_voluntary', false)
                    ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
                if ($isNormal) {
                    $query->where('is_closed', false);
                }
                $recounted = round((float) $query->sum(DB::raw('amount + COALESCE(gst_amount, 0)')), 2);

                if (abs($recounted - (float) $statement->total_amount) < 0.01) {
                    return;
                }

                DB::transaction(function () use ($statement, $recounted): void {
                    $updated = DB::table('expense_statements')
                        ->where('id', $statement->id)
                        ->where('total_amount', $statement->total_amount)
                        ->update(['total_amount' => $recounted]);

                    if ($updated === 1) {
                        AuditLog::query()->create([
                            'user_id' => $statement->user_id,
                            'module' => 'expense_statement',
                            'record_id' => $statement->id,
                            'action' => 'data_fix',
                            'old_values' => ['total_amount' => (float) $statement->total_amount],
                            'new_values' => ['total_amount' => $recounted],
                            'reason' => self::BACKUP_REASON,
                        ]);
                    }
                });

                Log::info('Data fix: statement total recounted', ['statement_id' => $statement->id, 'old' => (float) $statement->total_amount, 'new' => $recounted]);
            });
    }

    /**
     * Put the old totals back on the statements this fix changed.
     */
    public function down(): void
    {
        AuditLog::query()
            ->where('module', 'expense_statement')
            ->where('action', 'data_fix')
            ->where('reason', self::BACKUP_REASON)
            ->orderByDesc('id')
            ->get()
            ->each(function (AuditLog $backup): void {
                DB::transaction(function () use ($backup): void {
                    DB::table('expense_statements')
                        ->where('id', $backup->record_id)
                        ->update(['total_amount' => $backup->old_values['total_amount'] ?? 0]);
                    $backup->delete();
                });
            });
    }
};
