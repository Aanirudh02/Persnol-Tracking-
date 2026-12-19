<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();
        });
        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignId('note_section_id')->nullable()->constrained()->nullOnDelete(); // empty is Normal notes
            $table->boolean('is_my_day')->default(false); // the one page of its day
        });

        foreach (DB::table('users')->orderBy('id')->pluck('id') as $userId) {
            foreach (['Lessons', 'Ideas'] as $name) {
                DB::table('note_sections')->insert(['user_id' => $userId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('note_section_id');
            $table->dropColumn('is_my_day');
        });
        Schema::dropIfExists('note_sections');
    }
};
