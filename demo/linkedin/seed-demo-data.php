<?php

/**
 * ExpenseHub LinkedIn demo data: fictional people, about three months of money records.
 *
 * NOT part of the application. Nothing loads, schedules or calls this file: no migration, seeder, service
 * provider, Dockerfile step or CI job refers to it. It runs only when a person types the command in
 * demo/linkedin/README.md, against a brand-new SQLite file whose name starts with "expensehub-demo".
 *
 * It refuses to write anything unless ALL of these hold:
 *  - EXPENSEHUB_DEMO_CONFIRM is "write-demo-data-to-throwaway-sqlite";
 *  - the app is not in production and its config is not cached (a cached config ignores the shell's DB_* values);
 *  - the default connection is SQLite, with no DB_URL, on a file named expensehub-demo*.sqlite (never :memory:);
 *  - that file holds exactly one user, the fictional demo account, and no money records yet.
 *
 * Everything is written in one transaction, through the app's own models and services, so the derived
 * pieces (normal copies of personal expenses, family money links, credit filings, recurring links) are
 * made the same way the pages make them.
 *
 * Usage: see demo/linkedin/README.md. Every name, number and place below is made up.
 */

use App\Models\CreditDebt;
use App\Models\DailyBalance;
use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Models\Friend;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CreditDebtPaymentService;
use App\Services\DailyRegisterService;
use App\Services\FamilyMoveService;
use App\Services\FinanceLinkService;
use App\Services\RecurringTracker;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

const DEMO_EMAIL = 'arjun.demo@example.com';
const DEMO_CONFIRM = 'write-demo-data-to-throwaway-sqlite';

/*
|--------------------------------------------------------------------------
| 1. Safety checks. Nothing is written before all of them pass.
|--------------------------------------------------------------------------
*/

$refuse = function (string $why): never {
    throw new RuntimeException('Demo data NOT written: '.$why);
};

if (getenv('EXPENSEHUB_DEMO_CONFIRM') !== DEMO_CONFIRM) {
    $refuse('set EXPENSEHUB_DEMO_CONFIRM='.DEMO_CONFIRM.' to confirm this is the throwaway demo database.');
}
if (app()->environment('production')) {
    $refuse('APP_ENV is production.');
}
if (app()->configurationIsCached()) {
    $refuse('config is cached (bootstrap/cache/config.php), so the shell DB_* values would be ignored. Run php artisan config:clear.');
}

$connection = DB::connection();
$connectionName = $connection->getName();
if ($connection->getDriverName() !== 'sqlite') {
    $refuse("the default connection \"{$connectionName}\" is {$connection->getDriverName()}, not sqlite.");
}
if (filled(config("database.connections.{$connectionName}.url"))) {
    $refuse('DB_URL is set; it could point somewhere else. Set DB_URL to an empty value.');
}
$databaseFile = (string) $connection->getDatabaseName();
if ($databaseFile === ':memory:' || preg_match('/^expensehub-demo[\w.-]*\.sqlite$/', basename($databaseFile)) !== 1) {
    $refuse("the database file is \"{$databaseFile}\"; it must be a file named expensehub-demo*.sqlite.");
}
if (User::query()->count() !== 1 || ! User::query()->where('email', DEMO_EMAIL)->exists()) {
    $refuse('the database must hold exactly one user, '.DEMO_EMAIL.' (a fresh migrate:fresh --seed with the demo ADMIN_* values).');
}
if (Expense::withTrashed()->exists() || Income::withTrashed()->exists() || PersonalExpense::withTrashed()->exists()) {
    $refuse('the database already has money records; start again from a new file.');
}

/*
|--------------------------------------------------------------------------
| 2. The data.
|--------------------------------------------------------------------------
*/

$summary = DB::transaction(function (): array {
    $user = User::query()->where('email', DEMO_EMAIL)->firstOrFail();
    $userId = $user->id;
    // Audit lines and helpers that read the signed-in person get the demo account
    auth()->setUser($user);

    $today = today();
    // About three months of history, so the recurring pages have enough repeats to find
    $start = $today->copy()->subMonthsNoOverflow(3)->startOfMonth();
    $count = ['expenses' => 0, 'incomes' => 0, 'personal' => 0, 'fuel' => 0, 'moves' => 0, 'credits' => 0];

    $dayRecord = fn (Carbon $date): int => DailyRecord::forUserOnDate($userId, $date->toDateString())->id;

    /*
     * Categories. The seeders give shared ones (Food, Snacks, Petrol, Travel, Entertainment...);
     * the demo account adds its own, with one main category that has subcategories.
     */
    $normalCategory = function (string $name, string $color = '#64748b', string $icon = 'tag', ?int $parentId = null) use ($userId): int {
        $shared = $parentId === null
            ? ExpenseCategory::query()->whereNull('user_id')->whereNull('parent_id')->where('name', $name)->where('is_archived', false)->first()
            : null;

        return ($shared ?? ExpenseCategory::query()->firstOrCreate(
            ['user_id' => $userId, 'name' => $name, 'parent_id' => $parentId],
            ['icon' => $icon, 'color' => $color, 'is_archived' => false, 'is_voluntary' => false],
        ))->id;
    };
    $personalCategory = fn (string $name, string $color = '#64748b', string $icon = 'tag'): int => PersonalExpenseCategory::query()->firstOrCreate(
        ['user_id' => $userId, 'name' => $name, 'parent_id' => null],
        ['icon' => $icon, 'color' => $color, 'is_archived' => false],
    )->id;

    $cat = [
        'food' => $normalCategory('Food', '#f97316', 'utensils'),
        'snacks' => $normalCategory('Snacks', '#eab308', 'cookie'),
        'travel' => $normalCategory('Travel', '#06b6d4', 'bus'),
        'entertainment' => $normalCategory('Entertainment', '#3b82f6', 'film'),
        'petrol' => $normalCategory('Petrol', '#ef4444', 'fuel'),
        'groceries' => $normalCategory('Groceries', '#16a34a', 'shopping-basket'),
        'rent' => $normalCategory('Rent', '#7c3aed', 'home'),
        'household' => $normalCategory('Household', '#db2777', 'heart'),
        'subscriptions' => $normalCategory('Subscriptions', '#0ea5e9', 'repeat'),
    ];
    $utilities = $normalCategory('Utilities', '#64748b', 'zap');
    $cat['electricity'] = $normalCategory('Electricity', '#64748b', 'zap', $utilities);
    $cat['broadband'] = $normalCategory('Broadband', '#64748b', 'wifi', $utilities);
    $cat['mobile'] = $normalCategory('Mobile recharge', '#64748b', 'smartphone', $utilities);
    $cat['tv'] = $normalCategory('TV recharge', '#64748b', 'zap', $utilities);

    $pcat = [
        'me' => $personalCategory('Me', '#6366f1', 'user-check'),
        'family' => $personalCategory('Family', '#8b5cf6', 'heart'),
        'shopping' => $personalCategory('Shopping', '#ec4899', 'shopping-bag'),
        'snacks' => $personalCategory('Weekend Snacks', '#f59e0b', 'cookie'),
        'groceries' => $personalCategory('Groceries', '#16a34a', 'shopping-basket'),
        'health' => $personalCategory('Health', '#10b981', 'heart-pulse'),
        'education' => $personalCategory('Education', '#8b5cf6', 'graduation-cap'),
        'household' => $personalCategory('Household', '#db2777', 'home'),
    ];

    $salaryCategory = IncomeCategory::query()->whereNull('user_id')->where('name', 'Salary')->value('id');

    /*
     * Wallets and the cash register. The seeders made a wallet per payment method with 0;
     * these are the starting amounts on the first day of the demo.
     */
    // One main account used through UPI, plus cash in the wallet
    $openings = ['UPI' => 15000, 'Cash' => 3000, 'Bank Transfer' => 0, 'Card' => 0, 'Other' => 0];
    foreach ($openings as $method => $amount) {
        PaymentWallet::query()->updateOrCreate(
            ['user_id' => $userId, 'payment_method' => $method],
            ['is_enabled' => $amount > 0, 'opening_balance' => $amount, 'opening_as_of' => $start->toDateString()],
        );
    }

    /*
     * Record makers.
     */
    $expense = function (Carbon $date, string $time, string $description, float $amount, string $method, int $categoryId) use ($userId, $dayRecord, &$count): Expense {
        $count['expenses']++;

        return Expense::create([
            'user_id' => $userId,
            'daily_record_id' => $dayRecord($date),
            'category_id' => $categoryId,
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $date->toDateString(),
            'time' => $time,
            'description' => $description,
            'payment_method' => $method,
            'paid_by' => 'Me',
            'paid_by_type' => 'me',
            'is_voluntary' => false,
            'is_archived' => false,
        ]);
    };
    $income = function (Carbon $date, string $time, string $source, string $description, float $amount, string $method, ?int $categoryId = null) use ($userId, $dayRecord, &$count): Income {
        $count['incomes']++;

        return Income::create([
            'user_id' => $userId,
            'daily_record_id' => $dayRecord($date),
            'category_id' => $categoryId,
            'amount' => $amount,
            'source' => $source,
            'date' => $date->toDateString(),
            'time' => $time,
            'payment_method' => $method,
            'tally_mode' => 'separate',
            'description' => $description,
        ]);
    };
    $personal = function (Carbon $date, string $time, string $description, float $amount, string $method, int $categoryId, string $doneBy) use ($userId, &$count): PersonalExpense {
        $count['personal']++;

        $record = PersonalExpense::create([
            'user_id' => $userId,
            'category_id' => $categoryId,
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $date->toDateString(),
            'time' => $time,
            'description' => $description,
            'payment_method' => $method,
            'done_by' => $doneBy,
            'is_voluntary' => false,
            'is_archived' => false,
        ]);

        // What I paid myself is also my normal expense: the "Record as normal expense" action of the list
        if ($doneBy === 'Me') {
            $record->syncLinkedNormalExpense();
        }

        return $record;
    };
    $inPeriod = fn (Carbon $date): bool => $date->betweenIncluded($start, $today);

    /*
     * Everyday spending, by weekday. Fixed patterns (no random numbers), so totals are the same on every run.
     */
    foreach (CarbonPeriod::create($start, $today) as $day) {
        $day = Carbon::parse($day)->startOfDay();
        $weekday = $day->dayOfWeekIso;
        $week = intdiv((int) $start->diffInDays($day), 7);

        if ($weekday <= 5) {
            $expense($day, '13:10', 'Office canteen lunch', 120, 'UPI', $cat['food']);
        }
        if ($weekday === 2 || $weekday === 4) {
            $expense($day, '17:15', 'Tea and samosa', 35, 'Cash', $cat['snacks']);
        }
        if ($weekday === 1 && $week % 2 === 0) {
            $expense($day, '08:40', 'Metro card top-up', 500, 'UPI', $cat['travel']);
        }
        if ($weekday === 5 && $week % 3 === 0) {
            $expense($day, '21:00', 'Dinner with colleagues', 680, 'UPI', $cat['food']);
        }
        if ($weekday === 6) {
            // The family's groceries: Amma buys them, so they are Personal expenses done by her
            $personal($day, '11:20', 'Weekly groceries - supermarket', [940, 1085, 870, 1010][$week % 4], 'UPI', $pcat['groceries'], 'Amma');
            $expense($day, '18:00', 'Snacks with friends', [180, 220, 150, 240][$week % 4], 'Cash', $cat['snacks']);
        }
        if ($weekday === 7) {
            $personal($day, '08:10', 'Milk and bread', 85, 'Cash', $pcat['groceries'], 'Amma');
            if ($week % 2 === 1) {
                $expense($day, '18:30', 'Movie tickets', 420, 'UPI', $cat['entertainment']);
            }
        }
    }
    $expense($today, '09:15', 'Morning coffee', 60, 'Cash', $cat['snacks']);

    /*
     * Family: three members and what they hold. Balances are never stored; the Family money page works them out.
     */
    $amma = FamilyMember::create(['user_id' => $userId, 'name' => 'Amma', 'relationship' => 'Mother', 'opening_balance' => 2500, 'opening_as_of' => $start->toDateString()]);
    $appa = FamilyMember::create(['user_id' => $userId, 'name' => 'Appa', 'relationship' => 'Father', 'opening_balance' => 3000, 'opening_as_of' => $start->toDateString()]);
    $kavya = FamilyMember::create(['user_id' => $userId, 'name' => 'Kavya', 'relationship' => 'Sister', 'details' => 'College student', 'opening_balance' => 500, 'opening_as_of' => $start->toDateString()]);
    $moves = app(FamilyMoveService::class);
    $move = function (Carbon $date, ?FamilyMember $from, ?FamilyMember $to, float $amount, string $method, string $notes, bool $fromOutside = false, bool $linked = false) use ($moves, $userId, $cat, &$count): FamilyMove {
        $count['moves']++;

        return $moves->save($userId, [
            'date' => $date->toDateString(),
            'from_member_id' => $from?->id,
            'to_member_id' => $to?->id,
            'is_from_outside' => $fromOutside,
            'amount' => $amount,
            'payment_method' => $method,
            'notes' => $notes,
        ], $linked, $linked ? $cat['household'] : null);
    };

    /*
     * Monthly items: salary, rent, bills, subscriptions, household money and the family's own spending.
     */
    $monthIndex = 0;
    for ($month = $start->copy(); $month->lte($today); $month->addMonthNoOverflow(), $monthIndex++) {
        $on = fn (int $day): Carbon => $month->copy()->day(min($day, $month->daysInMonth));
        $when = fn (int $day, callable $make) => $inPeriod($on($day)) ? $make($on($day)) : null;

        // My money
        $when(1, fn (Carbon $d) => $income($d, '10:05', 'Salary', 'Monthly salary', 45000, 'UPI', $salaryCategory));
        $when(3, fn (Carbon $d) => $expense($d, '09:30', 'House rent', 12000, 'UPI', $cat['rent']));
        $when(5, fn (Carbon $d) => $expense($d, '10:00', 'Broadband bill', 799, 'UPI', $cat['broadband']));
        $when(10, fn (Carbon $d) => $expense($d, '20:15', 'Mobile recharge', 299, 'UPI', $cat['mobile']));
        $when(12, fn (Carbon $d) => $expense($d, '18:40', 'Electricity bill', [1180, 1340, 1265, 1420][$monthIndex % 4], 'UPI', $cat['electricity']));
        $when(15, fn (Carbon $d) => $expense($d, '07:00', 'Music subscription', 119, 'UPI', $cat['subscriptions']));
        $when(18, fn (Carbon $d) => $income($d, '16:30', 'Freelance', 'Freelance website work', [3000, 4500, 2500, 4000][$monthIndex % 4], 'UPI'));
        $when(20, fn (Carbon $d) => $expense($d, '07:05', 'OTT recharge', 199, 'UPI', $cat['subscriptions']));
        $when(6, fn (Carbon $d) => $expense($d, '19:10', 'TV recharge', 679, 'UPI', $cat['tv']));
        $when(8, fn (Carbon $d) => $personal($d, '06:45', 'Gym membership', 1200, 'UPI', $pcat['me'], 'Me'));

        // Household money: from me to Amma, also my expense (category Household)
        $when(2, fn (Carbon $d) => $move($d, null, $amma, 8000, 'UPI', 'Household money for the month', linked: true));
        // Appa's pension comes from outside; he gives Kavya her pocket money
        $when(1, fn (Carbon $d) => $move($d, null, $appa, 5000, 'Bank Transfer', 'Pension', fromOutside: true));
        $when(7, fn (Carbon $d) => $move($d, $appa, $kavya, 1000, 'Cash', 'Pocket money'));

        // What the family paid themselves (Personal expenses, "Done by" the member)
        $when(1, fn (Carbon $d) => $personal($d, '07:30', 'Milk for the month', 1560, 'Cash', $pcat['groceries'], 'Amma'));
        foreach ([9 => 340, 16 => 385, 23 => 360] as $day => $amount) {
            $when($day, fn (Carbon $d) => $personal($d, '18:20', 'Vegetables and fruits', $amount, 'Cash', $pcat['groceries'], 'Amma'));
        }
        if ($monthIndex % 2 === 0) {
            $when(20, fn (Carbon $d) => $personal($d, '11:00', 'Cooking gas cylinder', 905, 'Cash', $pcat['household'], 'Amma'));
        }
        $when(14, fn (Carbon $d) => $personal($d, '10:30', 'Pharmacy - monthly medicines', 640, 'Cash', $pcat['health'], 'Appa'));
        $when(22, fn (Carbon $d) => $personal($d, '09:00', 'Kavya college bus fee', 1800, 'UPI', $pcat['education'], 'Appa'));
        $when(11, fn (Carbon $d) => $personal($d, '16:10', 'Stationery and printouts', 260, 'Cash', $pcat['education'], 'Kavya'));
        $when(24, fn (Carbon $d) => $personal($d, '17:40', 'College canteen', 180, 'Cash', $pcat['snacks'], 'Kavya'));
        $when(27, fn (Carbon $d) => $personal($d, '20:00', 'Mobile recharge', 239, 'UPI', $pcat['me'], 'Kavya'));
    }

    // A few one-off personal expenses of my own
    foreach ([
        [16, '19:00', 'Haircut', 250, 'Cash', 'me'],
        [47, '20:30', 'Birthday gift for Kavya', 1499, 'UPI', 'family'],
        [75, '15:20', 'Running shoes', 2799, 'UPI', 'shopping'],
    ] as [$daysIn, $time, $description, $amount, $method, $category]) {
        $date = $start->copy()->addDays($daysIn);
        if ($inPeriod($date)) {
            $personal($date, $time, $description, $amount, $method, $pcat[$category], 'Me');
        }
    }

    /*
     * Vehicles and petrol. The seeders gave the account one default scooter; it becomes the demo scooter.
     */
    $scooter = Vehicle::query()->where('user_id', $userId)->where('is_default', true)->first() ?? new Vehicle(['user_id' => $userId, 'is_default' => true]);
    $scooter->fill(['name' => 'Activa 6G', 'make' => 'Honda', 'model' => 'Activa 6G', 'year' => 2021, 'vehicle_type' => 'scooty', 'fuel_type' => 'Petrol', 'default_mileage_kmpl' => 48, 'tank_capacity_litres' => 5.3, 'is_active' => true])->save();
    $car = Vehicle::create(['user_id' => $userId, 'name' => 'Swift (family car)', 'make' => 'Maruti', 'model' => 'Swift', 'year' => 2019, 'vehicle_type' => 'car', 'fuel_type' => 'Petrol', 'default_mileage_kmpl' => 18, 'tank_capacity_litres' => 37, 'is_default' => false, 'is_active' => true]);

    $pricePerLitre = 102.63;
    $fill = function (Vehicle $vehicle, Carbon $date, string $time, float $amount, int $odometer, string $station) use ($userId, $dayRecord, $pricePerLitre, $cat, &$count): void {
        $count['fuel']++;
        $fuel = FuelEntry::create([
            'user_id' => $userId,
            'vehicle_id' => $vehicle->id,
            'daily_record_id' => $dayRecord($date),
            'date' => $date->toDateString(),
            'time' => $time,
            'amount' => $amount,
            'litres' => round($amount / $pricePerLitre, 2),
            'price_per_litre' => $pricePerLitre,
            'odometer' => $odometer,
            'petrol_station' => $station,
            'payment_method' => 'UPI',
        ]);
        // As the petrol form does with "Add as expense"
        $count['expenses']++;
        $linked = Expense::create([
            'user_id' => $userId,
            'daily_record_id' => $fuel->daily_record_id,
            'category_id' => $cat['petrol'],
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $fuel->date,
            'time' => $time,
            'description' => 'Petrol - '.$station,
            'payment_method' => 'UPI',
            'paid_by' => 'Me',
            'paid_by_type' => 'me',
        ]);
        $fuel->update(['expense_id' => $linked->id]);
    };

    // Scooter: a fill about every 12 days; the odometer moves by what the litres allow at ~48 km/L
    $odometer = 18240;
    foreach ([3, 15, 27, 39, 51, 63, 75, 87, 99] as $at => $daysIn) {
        $date = $start->copy()->addDays($daysIn);
        if (! $inPeriod($date)) {
            break;
        }
        $amount = [400, 420, 380, 450, 400, 410, 430, 390, 420][$at];
        $fill($scooter, $date, '08:25', $amount, $odometer, 'Fuel station - Main Road');
        $odometer += (int) round($amount / $pricePerLitre * 47.5);
    }
    // Car: one fill a month, on the 13th
    $carOdometer = 42150;
    for ($month = $start->copy(); $month->lte($today); $month->addMonthNoOverflow()) {
        $date = $month->copy()->day(13);
        if ($inPeriod($date)) {
            $fill($car, $date, '19:10', 2000, $carOdometer, 'Fuel station - Highway');
            $carOdometer += 335;
        }
    }

    /*
     * Friends: money lent, money owed, and what came back. Same steps as the Credits page.
     */
    $payments = app(CreditDebtPaymentService::class);
    $links = app(FinanceLinkService::class);
    $friend = fn (string $name, string $role): Friend => Friend::create(['user_id' => $userId, 'name' => $name, 'role' => $role]);
    $rahul = $friend('Rahul Verma', 'Friend');
    $sneha = $friend('Sneha Iyer', 'Colleague');
    $karthik = $friend('Karthik Raman', 'Friend');

    $lendingCategory = ExpenseCategory::query()->firstOrCreate(['name' => 'Loan / Lending', 'user_id' => null], ['icon' => 'hand-coins', 'color' => '#6366f1', 'is_archived' => false, 'is_voluntary' => false]);
    $repaymentCategory = ExpenseCategory::query()->firstOrCreate(['name' => 'Debt Repayment', 'user_id' => null], ['icon' => 'hand-coins', 'color' => '#6366f1', 'is_archived' => false, 'is_voluntary' => false]);
    $creditReceived = IncomeCategory::query()->firstOrCreate(['name' => 'Credit Received', 'user_id' => null], ['icon' => 'wallet', 'color' => '#0ea5e9', 'is_archived' => false]);

    $creditDebt = function (Friend $friend, string $type, Carbon $date, float $amount, string $method, string $description, ?Carbon $due = null) use ($userId, &$count): CreditDebt {
        $count['credits']++;

        return CreditDebt::create([
            'user_id' => $userId,
            'friend_id' => $friend->id,
            'type' => $type,
            'amount' => $amount,
            'amount_paid' => 0,
            'payment_method' => $method,
            'date' => $date->toDateString(),
            'description' => $description,
            'due_date' => $due?->toDateString(),
            'source' => 'manual',
            'status' => 'yet_to_pay',
        ]);
    };

    // 1. I lent Rahul 3,000; he paid back 1,500 in cash (that payment is my income)
    $lentOn = $start->copy()->addDays(20);
    $debt = $creditDebt($rahul, 'debt', $lentOn, 3000, 'UPI', 'Laptop repair', $lentOn->copy()->addDays(60));
    $lent = $expense($lentOn, '14:00', 'Lent to Rahul Verma (Laptop repair)', 3000, 'UPI', $lendingCategory->id);
    $lent->update(['credit_debt_id' => $debt->id, 'notes' => 'Linked to Debt #'.$debt->id]);
    $debt->update(['linked_expense_id' => $lent->id]);
    $payments->add($debt, ['amount' => 1500, 'paid_on' => $start->copy()->addDays(41)->toDateString(), 'payment_method' => 'Cash'], true);
    $count['incomes']++;
    $links->syncCreditDebtToFriend($debt->fresh());

    // 2. Sneha paid for my concert ticket (the spend is my expense); I paid her back in full, not filed again
    $ticketOn = $start->copy()->addDays(57);
    $owed = $creditDebt($sneha, 'credit', $ticketOn, 1200, 'UPI', 'Concert ticket');
    $ticket = $expense($ticketOn, '19:45', 'On credit from Sneha Iyer (Concert ticket)', 1200, 'UPI', $repaymentCategory->id);
    $ticket->update(['credit_debt_id' => $owed->id, 'notes' => 'Linked to Credit #'.$owed->id]);
    $owed->update(['linked_expense_id' => $ticket->id]);
    $payments->add($owed, ['amount' => 1200, 'paid_on' => $start->copy()->addDays(64)->toDateString(), 'payment_method' => 'UPI'], false);
    $links->syncCreditDebtToFriend($owed->fresh());

    // 3. Karthik lent me 2,000 in cash (my income); I have paid 1,000 back (my expense), 1,000 still due
    $borrowedOn = $today->copy()->subDays(18);
    $borrowed = $creditDebt($karthik, 'credit', $borrowedOn, 2000, 'Cash', 'Cash for the weekend trip', $today->copy()->addDays(14));
    $got = $income($borrowedOn, '12:30', 'Credit from: Karthik Raman', 'Got on credit from Karthik Raman (Cash for the weekend trip)', 2000, 'Cash', $creditReceived->id);
    $got->update(['credit_debt_id' => $borrowed->id, 'notes' => 'Linked to Credit #'.$borrowed->id]);
    $borrowed->update(['linked_income_id' => $got->id]);
    $payments->add($borrowed, ['amount' => 1000, 'paid_on' => $today->copy()->subDays(6)->toDateString(), 'payment_method' => 'UPI'], true);
    $count['expenses']++;
    $links->syncCreditDebtToFriend($borrowed->fresh());

    /*
     * Recurring: a few items the person chose to track (they show in Coming up). Electricity, the music
     * subscription and the freelance income are left for the app to suggest by itself.
     */
    $tracker = app(RecurringTracker::class);
    $track = fn (string $book, string $name, float $amount, ?int $categoryId = null): RecurringMark => $tracker->save(
        new RecurringMark(['user_id' => $userId, 'book' => $book]),
        ['name' => $name, 'match' => RecurringMark::ITEM, 'category_id' => $categoryId, 'timing' => '1 month', 'usual_amount' => $amount],
    );
    $track('normal', 'House rent', 12000, $cat['rent']);
    $track('normal', 'Broadband bill', 799, $cat['broadband']);
    $track('normal', 'Mobile recharge', 299, $cat['mobile']);
    $track('normal', 'OTT recharge', 199, $cat['subscriptions']);
    $track('normal', 'TV recharge', 679, $cat['tv']);
    $track('personal', 'Gym membership', 1200, $pcat['me']);
    $track('income', 'Monthly salary', 45000);

    /*
     * The register before 2026-12-01 opens each month at the last saved day's closing
     * (DailyRegisterService::CARRY_FROM_PREVIOUS_DAY_SINCE). Save the last day of each of those months,
     * as "Save Balances" on that day would, so the balances run on without a jump.
     */
    $register = app(DailyRegisterService::class);
    $carryFrom = Carbon::parse(DailyRegisterService::CARRY_FROM_PREVIOUS_DAY_SINCE);
    for ($month = $start->copy(); $month->lt($carryFrom) && $month->copy()->endOfMonth()->lt($today); $month->addMonthNoOverflow()) {
        $lastDay = $month->copy()->endOfMonth()->startOfDay();
        $computed = $register->getRegisterForDate($user, $lastDay)['categories'] ?? [];
        $categoriesData = [];
        foreach ($computed as $method => $figures) {
            $categoriesData[$method] = [
                'opening' => $figures['opening'],
                'adjustment' => 0.0,
                'adjustment_note' => null,
                'closing' => $figures['closing'],
                'is_opening_manual' => false,
                'is_closing_manual' => false,
            ];
        }
        $saved = DailyBalance::query()->where('user_id', $userId)->whereDate('record_date', $lastDay->toDateString())->first()
            ?? new DailyBalance(['user_id' => $userId, 'record_date' => $lastDay->toDateString()]);
        $saved->fill([
            'categories_data' => $categoriesData,
            'opening_balance' => array_sum(array_column($categoriesData, 'opening')),
            'manual_adjustment' => 0,
            'closing_balance' => array_sum(array_column($categoriesData, 'closing')),
            'is_opening_manual' => false,
            'is_closing_manual' => false,
        ])->save();
    }

    /*
     * SQLite keeps a date cast as "Y-m-d 00:00:00", while MySQL and PostgreSQL keep only the day. Pages that
     * match a day exactly (the register's lists of a day) would find nothing here, so store the day, as production does.
     */
    foreach (['expenses' => 'date', 'incomes' => 'date', 'personal_expenses' => 'date', 'fuel_entries' => 'date', 'family_moves' => 'date', 'credit_debts' => 'date', 'credit_debt_payments' => 'paid_on'] as $table => $column) {
        DB::table($table)->update([$column => DB::raw("substr({$column}, 1, 10)")]);
    }

    return ['from' => $start->toDateString(), 'to' => $today->toDateString(), ...$count];
});

echo 'Demo data written to '.$databaseFile.PHP_EOL.json_encode($summary, JSON_PRETTY_PRINT).PHP_EOL;
