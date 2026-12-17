<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the user decided about entries that repeat (tracked, stopped or refused), and the monthly payment
 * of a credit or debt. Dates, amounts and changes are worked out from the entries, never saved here.
 */
return new class extends Migration
{
    private const LINKED_TABLES = ['expenses', 'personal_expenses', 'incomes'];

    public function up(): void
    {
        Schema::create('recurring_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('book', 10); // normal, personal, income
            $table->string('match', 10)->default('item'); // item (the description), category
            $table->foreignId('category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->foreignId('personal_category_id')->nullable()->constrained('personal_expense_categories')->nullOnDelete();
            $table->string('name');
            $table->string('match_key')->nullable();
            $table->json('also_keys')->nullable(); // other descriptions the user said are the same item
            $table->json('refused_keys')->nullable(); // descriptions the user said are another item
            $table->unsignedSmallInteger('every_count')->nullable(); // both empty: no fixed time
            $table->string('every_unit', 10)->nullable(); // day, week, month, year
            $table->decimal('usual_amount', 12, 2)->nullable();
            $table->date('next_date')->nullable(); // set by the user, used until a newer entry comes
            $table->date('next_date_after')->nullable(); // the last entry when next_date was set
            $table->boolean('set_by_user')->default(false); // the timing was chosen by the user
            $table->string('timing_refused', 20)->nullable(); // the timing the user said no to
            $table->date('asked_on')->nullable(); // "Still running" was answered on this day
            $table->date('stopped_on')->nullable();
            $table->string('stop_reason')->nullable();
            $table->string('status', 10)->default('tracked'); // tracked, stopped, refused
            $table->timestamps();

            $table->index(['user_id', 'book', 'status']);
        });

        foreach (self::LINKED_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('recurring_mark_id')->nullable()->constrained('recurring_marks')->nullOnDelete();
                if ($name !== 'incomes') {
                    $table->string('amount_change_note')->nullable();
                }
            });
        }

        Schema::table('credit_debts', function (Blueprint $table) {
            $table->decimal('monthly_amount', 12, 2)->nullable();
            $table->unsignedTinyInteger('monthly_day')->nullable();
            $table->date('monthly_from')->nullable(); // the first payment is due after this day
        });
    }

    public function down(): void
    {
        Schema::table('credit_debts', function (Blueprint $table) {
            $table->dropColumn(['monthly_amount', 'monthly_day', 'monthly_from']);
        });

        foreach (self::LINKED_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropConstrainedForeignId('recurring_mark_id');
                if ($name !== 'incomes') {
                    $table->dropColumn('amount_change_note');
                }
            });
        }

        Schema::dropIfExists('recurring_marks');
    }
};
