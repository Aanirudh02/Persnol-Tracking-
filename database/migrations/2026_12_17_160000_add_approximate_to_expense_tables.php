<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses whose exact amount is not known yet. approx_amount stays after the real amount is saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['expenses', 'personal_expenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_approximate')->default(false);
                $table->decimal('approx_amount', 12, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['expenses', 'personal_expenses'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['is_approximate', 'approx_amount']));
        }
    }
};
