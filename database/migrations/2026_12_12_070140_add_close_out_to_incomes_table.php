<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UI redesign part 4: income close-out.
 *
 * Additive only. Every new column is nullable, so existing incomes stay open and every
 * total and register closing means exactly what it meant before. Auto-close (Settings →
 * Income → "Close income after") is worked out when read, so it writes nothing here.
 * - closed_at / close_outcome / close_note: closed by the user as "kept" or "unaccounted".
 * - reopened_at: reopened once; such an income never auto-closes again.
 * - close_adjustment_date: the register day the "unaccounted" leftover is linked to.
 * - close_adjustment_amount: the adjustment this close added there (negative); empty when
 *   it only links to an adjustment the user already made. Reopening removes what was added.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
            $table->string('close_outcome', 20)->nullable();
            $table->string('close_note', 255)->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->date('close_adjustment_date')->nullable();
            $table->decimal('close_adjustment_amount', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            $table->dropColumn(['closed_at', 'close_outcome', 'close_note', 'reopened_at', 'close_adjustment_date', 'close_adjustment_amount']);
        });
    }
};
