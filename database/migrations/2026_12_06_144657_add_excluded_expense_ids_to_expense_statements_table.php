<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Items left out of a saved statement, kept so they can be put back. New nullable column only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_statements', function (Blueprint $table) {
            $table->json('excluded_expense_ids')->nullable()->after('custom_expense_ids');
        });
    }

    public function down(): void
    {
        Schema::table('expense_statements', function (Blueprint $table) {
            $table->dropColumn('excluded_expense_ids');
        });
    }
};
