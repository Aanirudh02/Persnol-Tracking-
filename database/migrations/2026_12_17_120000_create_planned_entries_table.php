<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses and income the user expects (Coming up), and Pause and Skip for recurring items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planned_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('book', 10); // normal, personal, income
            $table->string('name');
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('due_on');
            $table->foreignId('category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->foreignId('personal_category_id')->nullable()->constrained('personal_expense_categories')->nullOnDelete();
            $table->string('note')->nullable();
            $table->date('done_on')->nullable(); // made real on this day
            $table->timestamps();

            $table->index(['user_id', 'done_on', 'due_on']);
        });

        Schema::table('recurring_marks', function (Blueprint $table) {
            $table->date('paused_on')->nullable();
            $table->date('paused_until')->nullable(); // the day it runs again; empty: until the user resumes it
            $table->date('skipped_until')->nullable(); // turns up to this date are skipped
        });
    }

    public function down(): void
    {
        Schema::table('recurring_marks', function (Blueprint $table) {
            $table->dropColumn(['paused_on', 'paused_until', 'skipped_until']);
        });

        Schema::dropIfExists('planned_entries');
    }
};
