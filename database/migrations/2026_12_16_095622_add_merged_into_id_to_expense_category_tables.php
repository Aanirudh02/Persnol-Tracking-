<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merging two categories: the merged one is archived and points at the category that took its expenses.
 * Additive only: null (every existing category) means "not merged".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('parent_id')->constrained('expense_categories')->nullOnDelete();
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('parent_id')->constrained('personal_expense_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
        });
    }
};
