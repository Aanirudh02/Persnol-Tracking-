<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DETAILS = ['description', 'purpose', 'for_whom', 'place', 'take_along', 'is_postponed', 'moves'];

    public function up(): void
    {
        Schema::table('todo_tasks', function (Blueprint $table): void {
            $table->string('priority', 100)->default('low')->change(); // high, medium, low or a typed one
            $table->text('description')->nullable();
            $table->string('purpose', 200)->nullable();
            $table->string('for_whom', 100)->nullable();
            $table->string('place', 150)->nullable();
            $table->string('take_along', 200)->nullable();
            $table->boolean('is_postponed')->default(false);
            $table->json('moves')->nullable(); // [{from, to}] each time it was postponed
        });
    }

    public function down(): void
    {
        Schema::table('todo_tasks', fn (Blueprint $table) => $table->dropColumn(self::DETAILS));
    }
};
