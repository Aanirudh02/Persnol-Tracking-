<?php

use App\Models\AuditLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Bulk entry used to save an income's description into `source`. For those incomes,
 * move the text to `description` and set the source to "Other", unless the source
 * is already one of the user's income sources (e.g. it was fixed by editing).
 *
 * Safety: only incomes created by bulk entry, with no description and an unknown
 * source, are touched. Each original row is saved to audit_logs before it changes,
 * in the same transaction, and `down()` puts the originals back.
 */
return new class extends Migration
{
    private const BACKUP_REASON = 'Data fix: bulk income description moved out of source';

    public function up(): void
    {
        $bulkIncomeIds = DB::table('audit_logs')
            ->where('module', 'income')
            ->where('action', 'created')
            ->where('reason', 'Income created from bulk entry')
            ->pluck('record_id');

        if ($bulkIncomeIds->isEmpty()) {
            return;
        }

        $incomes = DB::table('incomes')
            ->whereIn('id', $bulkIncomeIds)
            ->where(fn ($query) => $query->whereNull('description')->orWhere('description', ''))
            ->get(['id', 'user_id', 'source', 'description', 'category_id']);

        foreach ($incomes as $income) {
            $knownSources = DB::table('lookup_options')
                ->where('type', 'income_source')
                ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $income->user_id))
                ->pluck('name')
                ->all();

            if (in_array($income->source, $knownSources, true)) {
                continue;
            }

            $categoryName = $income->category_id
                ? DB::table('income_categories')->where('id', $income->category_id)->value('name')
                : null;
            $sourceWasFallback = in_array($income->source, [null, '', 'Income', $categoryName], true);
            $newValues = [
                'source' => 'Other',
                'description' => $sourceWasFallback ? null : $income->source,
            ];

            DB::transaction(function () use ($income, $newValues): void {
                // Recheck inside the transaction: change it only if it is still unchanged
                $updated = DB::table('incomes')
                    ->where('id', $income->id)
                    ->where('source', $income->source)
                    ->where(fn ($query) => $query->whereNull('description')->orWhere('description', ''))
                    ->update($newValues);

                if ($updated === 1) {
                    AuditLog::query()->create([
                        'user_id' => $income->user_id,
                        'module' => 'income',
                        'record_id' => $income->id,
                        'action' => 'data_fix',
                        'old_values' => ['source' => $income->source, 'description' => $income->description],
                        'new_values' => $newValues,
                        'reason' => self::BACKUP_REASON,
                    ]);
                }
            });

            Log::info('Data fix: moved bulk income description out of source', ['income_id' => $income->id, 'from' => $income->source]);
        }
    }

    /**
     * Put back each income's original source and description from the saved backup.
     */
    public function down(): void
    {
        AuditLog::query()
            ->where('module', 'income')
            ->where('action', 'data_fix')
            ->where('reason', self::BACKUP_REASON)
            ->orderByDesc('id')
            ->get()
            ->each(function (AuditLog $backup): void {
                DB::transaction(function () use ($backup): void {
                    DB::table('incomes')->where('id', $backup->record_id)->update([
                        'source' => $backup->old_values['source'] ?? 'Other',
                        'description' => $backup->old_values['description'] ?? null,
                    ]);
                    $backup->delete();
                });
            });
    }
};
