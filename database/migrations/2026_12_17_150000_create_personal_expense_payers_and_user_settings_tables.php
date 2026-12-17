<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A personal expense paid by several people, the user's own part in the register, and settings of one person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_expense_payers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_expense_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100); // "Me" is the user
            $table->decimal('amount_given', 12, 2);
            $table->decimal('change_back', 12, 2)->default(0);
            $table->string('payment_method', 50);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('personal_expenses', function (Blueprint $table) {
            // The user's part left their money, but is not a normal expense
            $table->boolean('adjusts_register')->default(false);
        });

        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->text('value')->nullable(); // json
            $table->timestamps();

            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
        Schema::table('personal_expenses', fn (Blueprint $table) => $table->dropColumn('adjusts_register'));
        Schema::dropIfExists('personal_expense_payers');
    }
};
