<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The tick for settings that change the app for everybody. Only Admin has it at first; Admin can give it to
 * a role or a person on the Permissions page.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'shared-settings.edit', 'display_name' => 'Edit Settings for everybody', 'module' => 'Settings for everybody', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'shared-settings.edit')->delete();
    }
};
