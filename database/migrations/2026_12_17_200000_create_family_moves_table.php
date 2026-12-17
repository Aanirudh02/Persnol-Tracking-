<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_members', function (Blueprint $table) {
            // Empty until the user says how much the member had
            $table->decimal('opening_balance', 12, 2)->nullable();
            $table->date('opening_as_of')->nullable();
            $table->boolean('add_to_income')->default(false);
            $table->boolean('add_to_expense')->default(false);
        });

        Schema::create('family_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // Empty member = Me, unless is_from_outside
            $table->foreignId('from_member_id')->nullable()->constrained('family_members')->cascadeOnDelete();
            $table->foreignId('to_member_id')->nullable()->constrained('family_members')->cascadeOnDelete();
            $table->boolean('is_from_outside')->default(false);
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 50)->default('Cash');
            $table->string('notes', 255)->nullable();
            $table->foreignId('returns_move_id')->nullable()->constrained('family_moves')->cascadeOnDelete();
            $table->foreignId('income_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_moves');
        Schema::table('family_members', function (Blueprint $table) {
            $table->dropColumn(['opening_balance', 'opening_as_of', 'add_to_income', 'add_to_expense']);
        });
    }
};
