<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2.5b: money that comes back (not expense, not income).
 *
 * Additive only. Every new column is nullable, so existing rows mean exactly what they
 * meant before: `amount` stays the real cost and every total keeps working.
 * - change_received / change_method: change handed back on a payment (method it came back by;
 *   empty means the same method it was paid with).
 * - pay_back_expected_from / pay_back_expected_amount: "To be paid back by …" on an expense.
 * - money_backs: given back on an income, refund or paid back on an expense.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['expenses', 'personal_expenses'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->decimal('change_received', 12, 2)->nullable()->after('gst_amount');
                $table->string('change_method', 50)->nullable()->after('change_received');
                $table->string('pay_back_expected_from', 150)->nullable()->after('change_method');
                $table->decimal('pay_back_expected_amount', 12, 2)->nullable()->after('pay_back_expected_from');
            });
        }

        Schema::create('money_backs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->foreignId('income_id')->nullable()->constrained('incomes')->cascadeOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->cascadeOnDelete();
            $table->foreignId('personal_expense_id')->nullable()->constrained('personal_expenses')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 50);
            $table->date('date');
            $table->time('time')->nullable();
            $table->string('person', 150)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_backs');

        foreach (['expenses', 'personal_expenses'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['change_received', 'change_method', 'pay_back_expected_from', 'pay_back_expected_amount']);
            });
        }
    }
};
