<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\AccessService;
use Illuminate\Database\Seeder;

/**
 * The roles and their ticks come with the migrations. This only adds what is missing, so ticks changed on
 * the Permissions page are never overwritten.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Admin' => 'Admin', 'User' => 'Family member', 'Viewer' => 'Viewer'] as $name => $label) {
            Role::firstOrCreate(['name' => $name], ['display_name' => $label]);
        }
        foreach (AccessService::PAGES as $page => [$label, , $abilities]) {
            foreach ($abilities as $ability) {
                Permission::firstOrCreate(['name' => "{$page}.{$ability}"], ['display_name' => ucfirst($ability).' '.$label, 'module' => $label]);
            }
        }
    }
}
