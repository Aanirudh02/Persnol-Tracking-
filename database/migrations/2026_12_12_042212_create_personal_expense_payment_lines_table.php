<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: "Pay with more than one method" on a personal expense (UI redesign part 2).
 * Each line is what one method really paid (given less the change that came back on it).
 * Existing personal expenses, totals and register closings are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_expense_payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_expense_id')->constrained()->cascadeOnDelete();
            $table->string('payment_method', 50);
            $table->decimal('amount', 12, 2);
            $table->decimal('change_received', 12, 2)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_expense_payment_lines');
    }
};
