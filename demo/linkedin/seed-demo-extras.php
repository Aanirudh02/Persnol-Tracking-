<?php

/**
 * LifeTracker LinkedIn demo: a few fictional notes and to-dos for the demo account, for the short
 * "more features" scene. NOT part of the application; run only through demo/linkedin/run_demo_app.py,
 * after seed-demo-data.php, on the same throwaway SQLite file. Same safety checks as that script.
 */

use App\Models\DailyRecord;
use App\Models\Note;
use App\Models\TodoTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$refuse = function (string $why): never {
    throw new RuntimeException('Demo notes and to-dos NOT written: '.$why);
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
$user = User::query()->where('email', 'arjun.demo@example.com')->first() ?? $refuse('the demo account is missing.');
if (Note::query()->exists() || TodoTask::query()->exists()) {
    $refuse('notes or to-dos already exist.');
}

DB::transaction(function () use ($user): void {
    $today = today();
    $notes = [
        ['Budget idea for January', "Keep ₹5,000 aside on salary day.\nMove spare cash to UPI every Sunday.", true],
        ['Weekend trip: Mysuru', "Leave Saturday 6 am in the Swift.\nPetrol about ₹2,000, stay ₹3,500.", false],
        ['Interview prep', "Laravel queues, Eloquent relations, testing.\nPractise explaining one project end to end.", false],
        ['Books to read', "Atomic Habits\nThe Psychology of Money", false],
    ];
    foreach ($notes as $index => [$title, $content, $isPinned]) {
        Note::create(['user_id' => $user->id, 'title' => $title, 'content' => $content, 'date' => $today->copy()->subDays($index * 3)->toDateString(), 'is_pinned' => $isPinned]);
    }

    $tasks = [
        ['Pay electricity bill', 'high', 2, null],
        ['Renew Activa insurance', 'medium', 6, null],
        ['Book Swift service', 'medium', 10, null],
        ["Collect Kavya's fee receipt", 'low', 4, null],
        ['Buy groceries for the week', 'low', -1, $today->copy()->subDay()],
    ];
    foreach ($tasks as [$title, $priority, $dueIn, $doneAt]) {
        TodoTask::create(['user_id' => $user->id, 'title' => $title, 'priority' => $priority, 'due_on' => $today->copy()->addDays($dueIn)->toDateString(), 'done_at' => $doneAt]);
    }

    // The diary's sleep and wake-up times, so the morning prompts are answered as on any normal day
    $diary = fn (string $day, array $values): bool => (DailyRecord::query()->where('user_id', $user->id)->whereDate('record_date', $day)->first()
        ?? new DailyRecord(['user_id' => $user->id, 'record_date' => $day]))->fill($values)->save();
    $diary($today->copy()->subDay()->toDateString(), ['sleep_time' => '23:10']);
    $diary($today->toDateString(), ['wake_up_time' => '06:40']);
});

echo 'Demo notes: '.Note::query()->count().', to-dos: '.TodoTask::query()->count().PHP_EOL;
