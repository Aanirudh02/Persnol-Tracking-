<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments of one friend split. Credits and debts keep using credit_debt_payments.
 * Not income and not expense; reaches the Daily Cash Register only when in_register is on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('friend_split_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 20); // i_paid_friend, friend_paid_me
            $table->decimal('amount', 12, 2); // negative: extra money that was returned
            $table->date('paid_on');
            $table->string('payment_method', 50)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('in_register')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_payments');
    }
};
