<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a member really had on a day, when it was not what the app worked out.
     */
    public function up(): void
    {
        Schema::create('family_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_member_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            // When it was counted on the day itself; empty = at the end of that day
            $table->timestamp('counted_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['family_member_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_corrections');
    }
};
