<?php

/**
 * LifeTracker LinkedIn demo: two more fictional sign-ins, so the Permissions page has people to show.
 *
 * NOT part of the application. Run it only after seed-demo-data.php, on the same throwaway SQLite file,
 * through demo/linkedin/run_demo_app.py. It holds the same safety checks as seed-demo-data.php.
 *
 *  - Kavya Mehta: Family member (keeps her own records).
 *  - Suresh Mehta (Appa): Viewer, who may open Arjun's records but not change them.
 *
 * Every name and address below is made up; the passwords are random and never shown.
 */

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$refuse = function (string $why): never {
    throw new RuntimeException('Demo people NOT written: '.$why);
};

if (getenv('EXPENSEHUB_DEMO_CONFIRM') !== 'write-demo-data-to-throwaway-sqlite') {
    $refuse('set EXPENSEHUB_DEMO_CONFIRM=write-demo-data-to-throwaway-sqlite to confirm this is the throwaway demo database.');
}
if (app()->environment('production') || app()->configurationIsCached()) {
    $refuse('APP_ENV is production, or config is cached.');
}
$connection = DB::connection();
$databaseFile = (string) $connection->getDatabaseName();
if ($connection->getDriverName() !== 'sqlite' || filled(config('database.connections.'.$connection->getName().'.url'))
    || $databaseFile === ':memory:' || preg_match('/^expensehub-demo[\w.-]*\.sqlite$/', basename($databaseFile)) !== 1) {
    $refuse("the database is not a throwaway expensehub-demo*.sqlite file ({$databaseFile}).");
}
if (User::query()->pluck('email')->all() !== ['arjun.demo@example.com']) {
    $refuse('the database must hold only the demo account arjun.demo@example.com.');
}

$people = DB::transaction(function (): array {
    $arjun = User::query()->where('email', 'arjun.demo@example.com')->firstOrFail();
    $make = function (string $name, string $email, string $role): User {
        $person = User::create([
            'name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)),
            'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'is_active' => true,
        ]);
        $person->roles()->sync([Role::query()->where('name', $role)->value('id')]);

        return $person;
    };

    $make('Kavya Mehta', 'kavya.demo@example.com', 'User');
    $appa = $make('Suresh Mehta', 'suresh.demo@example.com', 'Viewer');
    DB::table('user_access')->insert(['user_id' => $appa->id, 'person_id' => $arjun->id, 'created_at' => now(), 'updated_at' => now()]);

    return User::query()->with('roles')->orderBy('id')->get()->map(fn (User $user): string => $user->name.' ('.$user->roles->first()?->display_name.')')->all();
});

echo 'Demo people: '.implode(', ', $people).PHP_EOL;
