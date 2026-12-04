<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bulk entry used to save an income's description into `source`. For those incomes,
 * move the text to `description` and set the source to "Other", unless the source
 * is already one of the user's income sources (e.g. it was fixed by editing).
 */
return new class extends Migration
{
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
            ->get(['id', 'user_id', 'source', 'category_id']);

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

            DB::table('incomes')->where('id', $income->id)->update([
                'source' => 'Other',
                'description' => $sourceWasFallback ? null : $income->source,
            ]);
        }
    }

    public function down(): void
    {
        //
    }
};
