<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UI redesign part 1: a subcategory can follow its main category's colour.
 * Additive only: null (every existing category) keeps its own colour; 'shade' or 'same' follows the main.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->string('color_link', 10)->nullable()->after('color');
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->string('color_link', 10)->nullable()->after('color');
        });
    }

    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn('color_link');
        });

        Schema::table('personal_expense_categories', function (Blueprint $table) {
            $table->dropColumn('color_link');
        });
    }
};
