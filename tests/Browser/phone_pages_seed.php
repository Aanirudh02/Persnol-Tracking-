<?php

/**
 * Sample data for phone_pages_test.py. Runs only inside its throwaway SQLite database
 * (the harness checks the connection before anything is migrated).
 */

use App\Models\CreditDebt;
use App\Models\CreditDebtPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PlannedEntry;
use App\Models\RecurringMark;
use App\Models\Settlement;
use App\Models\User;
use App\Services\RecurringTracker;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDriverName() !== 'sqlite') {
    throw new RuntimeException('Sample data is only for the throwaway SQLite database.');
}

$user = User::query()->orderBy('id')->firstOrFail();
$today = now()->startOfDay();
$people = collect(['Ravi', 'Priya Venkatasubramanian', 'Kumar', 'Anand'])
    ->mapWithKeys(fn (string $name): array => [$name => Friend::create(['user_id' => $user->id, 'name' => $name, 'role' => 'Friend', 'phone' => '90000 00001'])]);

$split = fn (string $who, string $what, float $total, float $mine, float $iPaid, int $daysAgo) => FriendSplit::create([
    'user_id' => $user->id, 'friend_id' => $people[$who]->id, 'description' => $what, 'date' => $today->copy()->subDays($daysAgo),
    'payment_method' => 'UPI', 'total_amount' => $total, 'my_share' => $mine, 'friend_share' => $total - $mine,
    'paid_by_me_amount' => $iPaid, 'paid_by_friend_amount' => $total - $iPaid,
]);
$dinner = $split('Ravi', 'Dinner at Saravana Bhavan after the project review meeting', 900, 450, 900, 4);
$dinner->payments()->create(['user_id' => $user->id, 'direction' => 'friend_paid_me', 'amount' => 200, 'paid_on' => $today, 'payment_method' => 'UPI', 'in_register' => true]);
$split('Ravi', 'Cab to airport', 400, 200, 400, 20);
$split('Priya Venkatasubramanian', 'Movie tickets', 800, 400, 800, 7);
$split('Anand', 'Trip fuel', 1000, 500, 0, 40);

$owed = fn (string $who, string $type, string $what, float $amount, float $paid, int $daysAgo) => tap(CreditDebt::create([
    'user_id' => $user->id, 'friend_id' => $people[$who]->id, 'type' => $type, 'amount' => $amount, 'amount_paid' => 0,
    'date' => $today->copy()->subDays($daysAgo), 'description' => $what, 'status' => 'yet_to_pay', 'source' => 'manual', 'payment_method' => 'Cash',
]), function (CreditDebt $item) use ($paid, $today): void {
    if ($paid > 0) {
        CreditDebtPayment::create(['credit_debt_id' => $item->id, 'amount' => $paid, 'paid_on' => $today, 'payment_method' => 'UPI', 'notes' => 'Part payment']);
        $item->refreshPaidAmount();
    }
});
$owed('Ravi', 'debt', 'Advance for tickets', 1500, 500, 12);
$owed('Ravi', 'credit', 'He paid my canteen bill', 250, 0, 9);
$owed('Kumar', 'credit', 'Lunch during review', 300, 160, 60);
$owed('Kumar', 'credit', 'Borrowed for rent', 1200, 1210, 15);
Settlement::create(['user_id' => $user->id, 'friend_id' => $people['Ravi']->id, 'amount' => 50, 'direction' => 'friend_paid_me', 'date' => $today->copy()->subDays(30), 'payment_method' => 'Cash']);

$category = fn (string $model, string $name, ?int $parent = null) => $model::firstOrCreate(['name' => $name, 'user_id' => $user->id, 'parent_id' => $parent]);
$bills = $category(ExpenseCategory::class, 'Bills');
$food = $category(ExpenseCategory::class, 'Food');
$transport = $category(ExpenseCategory::class, 'Transport');
$internet = $category(ExpenseCategory::class, 'Internet', $bills->id);
$mobile = $category(ExpenseCategory::class, 'Mobile recharge', $bills->id);
$tea = $category(ExpenseCategory::class, 'Tea & coffee', $food->id);
$bus = $category(ExpenseCategory::class, 'Bus', $transport->id);
$spend = fn (string $what, int $categoryId, float $amount, $date, string $method = 'UPI') => Expense::create([
    'user_id' => $user->id, 'category_id' => $categoryId, 'amount' => $amount, 'gst_amount' => 0, 'date' => $date, 'time' => '09:30',
    'description' => $what, 'payment_method' => $method, 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false,
]);
foreach (range(0, 5) as $month) {
    $date = $today->copy()->startOfMonth()->subMonthsNoOverflow($month)->addDays(4);
    if ($date->lte($today)) {
        $spend('Broadband bill, '.$date->format('F'), $internet->id, $month === 0 ? 589 : 649, $date);
        $spend('Airtel recharge', $mobile->id, $month < 2 ? 299 : 279, $date);
    }
}
foreach (range(1, 40) as $day) {
    $date = $today->copy()->subDays($day);
    if (! $date->isWeekend()) {
        $spend('Tea', $tea->id, 15, $date, 'Cash');
        $spend('Bus to college', $bus->id, $day > 15 ? 20 : 22, $date, 'Cash');
    }
}
$spend('Dinner at Saravana', $food->id, 900, $today->copy()->subDays(4));

$members = collect(['Mother', 'Father', 'Abba'])->map(fn (string $name) => FamilyMember::firstOrCreate(['user_id' => $user->id, 'name' => $name]));
[$mother, $father, $abba] = $members->all();
$father->update(['opening_balance' => 123456.75, 'opening_as_of' => $today->copy()->subDays(60), 'add_to_income' => true]);
$mother->update(['opening_balance' => 0, 'opening_as_of' => $today->copy()->subDays(20)]);
$abba->update(['opening_balance' => null, 'opening_as_of' => null, 'add_to_expense' => false]);
FamilyMove::query()->delete();
foreach ([[null, $father, 45000, true, 'Pension of the month'], [$father, $mother, 12500.5, false, 'For the house, groceries and the gas bill'], [$abba, $father, 300, false, null], [$father, null, 2000, false, 'For college fees and the bus pass']] as [$from, $to, $amount, $isOutside, $note]) {
    FamilyMove::create(['user_id' => $user->id, 'date' => $today->copy()->subDays(6), 'from_member_id' => $from?->id, 'to_member_id' => $to?->id, 'is_from_outside' => $isOutside, 'amount' => $amount, 'payment_method' => 'Cash', 'notes' => $note]);
}
$home = $category(PersonalExpenseCategory::class, 'Home');
$milk = $category(PersonalExpenseCategory::class, 'Milk', $home->id);
$family = $category(PersonalExpenseCategory::class, 'Family');
$medicines = $category(PersonalExpenseCategory::class, 'Medicines', $family->id);
$personal = fn (string $what, int $categoryId, float $amount, $date, string $by = 'Me', string $to = 'Family (all)') => PersonalExpense::create([
    'user_id' => $user->id, 'category_id' => $categoryId, 'amount' => $amount, 'date' => $date, 'time' => '08:00', 'description' => $what,
    'classification' => 'necessary', 'payment_method' => 'Cash', 'done_by' => $by, 'done_to' => $to, 'is_voluntary' => false,
]);
foreach (range(0, 30) as $i) {
    $personal('Milk', $milk->id, 30, $today->copy()->subDays($i * 2));
}
foreach (range(0, 3) as $month) {
    $personal('Medicines for Mother', $medicines->id, 700 + $month * 40, $today->copy()->subMonthsNoOverflow($month)->subDay(), 'Me', 'Mother');
}
$personal('Tap and sink repair', $home->id, 1400, $today->copy()->subDays(11), 'Father');

foreach (range(0, 3) as $month) {
    Income::create(['user_id' => $user->id, 'amount' => $month === 0 ? 3500 : 3000, 'source' => 'Family', 'description' => 'Monthly money from home', 'date' => $today->copy()->startOfMonth()->subMonthsNoOverflow($month)->addDays(2), 'time' => '10:00', 'payment_method' => 'UPI']);
}

// Tracked, stopped and waiting items for the recurring pages and Coming up
$track = function (string $book, string $name, string $timing, array $extra = []) use ($user): RecurringMark {
    $mark = new RecurringMark(['user_id' => $user->id, 'book' => $book]);

    return app(RecurringTracker::class)->save($mark, ['name' => $name, 'match' => RecurringMark::ITEM, 'timing' => $timing, ...$extra]);
};
$track('normal', 'Broadband bill', '1 month', ['category_id' => $internet->id]);
$track('normal', 'Tea', '1 day', ['category_id' => $tea->id]);
$track('normal', 'Two wheeler insurance renewal', '1 year', ['usual_amount' => 1850, 'next_date' => $today->copy()->addDays(9)->toDateString()]);
$old = $track('normal', 'Gym membership', '1 month');
app(RecurringTracker::class)->stop($old, $today->copy()->subDays(20)->toDateString(), 'Joined the college gym');
$track('personal', 'Medicines for Mother', '1 month', ['category_id' => $medicines->id]);
$track('income', 'Monthly money from home', '1 month');
CreditDebt::query()->where('description', 'Lunch during review')->update(['monthly_amount' => 50, 'monthly_day' => 20, 'monthly_from' => $today->copy()->subDays(60)]);

$personal('Vegetables and fruits', $home->id, 640, $today->copy()->subDays(5), 'Mother');
$personal('Temple flowers and lamp oil', $home->id, 210, $today->copy()->subDays(3), 'Grandmother');
$paused = $track('normal', 'Newspaper and weekly magazine', '1 month', ['usual_amount' => 240]);
app(RecurringTracker::class)->pause($paused, $today->copy()->addDays(40)->toDateString());
foreach ([
    ['normal', 'Bike service', 1400, 3, $transport->id, null, 'Change the oil and check the brakes too'],
    ['personal', 'Birthday gift for Mother', 1200, 12, null, $family->id, null],
    ['income', 'Scholarship from the college', 5000, 18, null, null, null],
    ['normal', 'Semester fees', null, -2, null, null, null],
    ['normal', 'Trip to Ooty with the project friends', 4500, 70, null, null, 'Bus, room and food'],
] as [$book, $name, $amount, $days, $categoryId, $personalCategoryId, $note]) {
    PlannedEntry::create(['user_id' => $user->id, 'book' => $book, 'name' => $name, 'amount' => $amount, 'due_on' => $today->copy()->addDays($days), 'category_id' => $categoryId, 'personal_category_id' => $personalCategoryId, 'note' => $note]);
}

echo 'seeded';
