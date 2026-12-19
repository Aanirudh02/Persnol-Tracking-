<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ABILITIES = ['view', 'create', 'edit', 'delete'];

    public function up(): void
    {
        Schema::create('todo_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('priority', 4)->default('low'); // high, low
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'done_at']);
        });

        // Every role can use the new page for its own records; Viewer only looks
        $roles = DB::table('roles')->where('name', '!=', 'Admin')->get(['id', 'name']);
        foreach (self::ABILITIES as $ability) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => "todos.{$ability}", 'display_name' => ucfirst($ability).' To-do', 'module' => 'To-do', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($roles as $role) {
                if ($role->name !== 'Viewer' || $ability === 'view') {
                    DB::table('permission_role')->insert(['role_id' => $role->id, 'permission_id' => $permissionId, 'others' => false, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_map(fn (string $ability): string => "todos.{$ability}", self::ABILITIES))->delete();
        Schema::dropIfExists('todo_tasks');
    }
};
