<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2.5a: one level of subcategories for normal and personal expense categories.
 * Additive only: every existing category stays a main category (parent_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('expense_categories')->nullOnDelete();
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('user_id')->constrained('personal_expense_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
