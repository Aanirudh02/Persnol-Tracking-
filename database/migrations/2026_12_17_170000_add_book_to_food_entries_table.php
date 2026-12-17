<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_entries', function (Blueprint $table) {
            $table->string('book', 20)->default('normal');
            $table->foreignId('personal_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['user_id', 'book', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('food_entries', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'book', 'date']);
            $table->dropConstrainedForeignId('personal_expense_id');
            $table->dropColumn('book');
        });
    }
};
