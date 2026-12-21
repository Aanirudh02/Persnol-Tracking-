<?php

/**
 * More sample data, so that no page is empty: trips, vehicles, petrol, odometer, food, activities, mistakes, notes, savings and
 * statements. After phone_pages_seed.php, and only in the throwaway SQLite database.
 */

use App\Models\Activity;
use App\Models\DailyRecord;
use App\Models\ExpenseStatement;
use App\Models\FoodEntry;
use App\Models\FuelEntry;
use App\Models\Lesson;
use App\Models\Mistake;
use App\Models\MistakeCategory;
use App\Models\Note;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Saving;
use App\Models\SavingsGoal;
use App\Models\ScooterTrip;
use App\Models\TodoTask;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\SpendingLimitService;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDriverName() !== 'sqlite') {
    throw new RuntimeException('Sample data is only for the throwaway SQLite database.');
}

$user = User::query()->orderBy('id')->firstOrFail();
$own = fn (int $daysAgo): array => ['user_id' => $user->id, 'date' => today()->subDays($daysAgo)];
$vehicle = Vehicle::create(['user_id' => $user->id, 'name' => 'Scooty Pep Plus of the family', 'make' => 'TVS', 'model' => 'Pep', 'fuel_type' => 'petrol', 'registration_number' => 'TN 01 AB 1234', 'default_mileage_kmpl' => 45, 'is_default' => true, 'is_active' => true]);
Vehicle::create(['user_id' => $user->id, 'name' => 'Old bike', 'fuel_type' => 'petrol', 'is_active' => true]);
App\Models\SavedPlace::create(['user_id' => $user->id, 'name' => 'Grandmother house near the old market, Kalapatti Main Road, Coimbatore 641048', 'latitude' => 11.07, 'longitude' => 77.03, 'keywords' => 'paati, market, old house']);
$fills = [];
foreach ([40, 25, 12, 2] as $at => $daysAgo) {
    $fills[] = FuelEntry::create([...$own($daysAgo), 'vehicle_id' => $vehicle->id, 'time' => '09:30', 'amount' => 300 + $at * 50, 'litres' => 3 + $at / 2, 'price_per_litre' => 102.5, 'odometer' => 12000 + $at * 150, 'petrol_station' => 'Indian Oil, Anna Nagar West Extension', 'payment_method' => 'UPI', 'notes' => 'Full tank']);
}
$group = OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'title' => 'Cycle in November', 'status' => 'completed', 'start_fuel_entry_id' => $fills[0]->id, 'end_fuel_entry_id' => $fills[1]->id, 'start_odometer' => 12000, 'end_odometer' => 12150, 'total_km' => 150, 'total_litres' => 3, 'total_fuel_cost' => 300, 'calculated_mileage' => 50, 'cost_per_km' => 2]);
OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'title' => 'Running cycle', 'status' => 'active', 'start_fuel_entry_id' => $fills[2]->id, 'start_odometer' => 12300]);
foreach ([12000, 12060, 12150] as $at => $km) {
    OdometerReading::create(['user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'odometer_group_id' => $group->id, 'reading_type' => 'trip', 'odometer_km' => $km, 'reading_date' => today()->subDays(40 - $at * 5), 'reading_time' => '10:00', 'trip_name' => 'Office and back', 'source_location' => 'Home', 'destination' => 'Office in Guindy', 'distance_km' => 60, 'notes' => 'Traffic near the bridge']);
}
foreach (range(1, 4) as $i) {
    ScooterTrip::create([...$own($i * 3), 'vehicle_id' => $vehicle->id, 'title' => 'Trip to the market and the library', 'start_time' => '09:00', 'end_time' => '10:15', 'start_address' => 'Anna Nagar, Chennai', 'end_address' => 'T Nagar, Chennai', 'distance_km' => 14.5, 'one_way_km' => 14.5, 'estimated_fuel_cost' => 33, 'purpose' => 'Shopping', 'status' => 'completed', 'notes' => 'Parking was full']);
    FoodEntry::create([...$own($i), 'item_name' => 'Masala dosa with extra chutney', 'quantity' => 1, 'amount' => 80, 'time' => '08:30', 'location' => 'Saravana Bhavan', 'paid_by' => 'Me', 'notes' => 'Good']);
    Activity::create([...$own($i), 'title' => 'Read a book on the terrace', 'start_time' => '18:00', 'end_time' => '19:00', 'duration_minutes' => 60, 'location' => 'Home', 'description' => 'Two chapters']);
    Note::create([...$own($i), 'title' => 'Things to buy for the new room', 'content' => 'Curtains, a lamp and a small table.', 'is_pinned' => $i === 1]);
    Saving::create(['user_id' => $user->id, 'amount' => 500 * $i, 'source' => 'Salary', 'goal_or_category' => 'Laptop', 'saved_date' => today()->subDays($i * 7), 'status' => 'saved', 'withdrawn_amount' => 0, 'notes' => 'Each month']);
    TodoTask::factory()->create(['user_id' => $user->id, 'title' => 'Renew the insurance of the scooter before it ends']);
}
TodoTask::query()->where('user_id', $user->id)->first()->update(['due_on' => today()->subDay()]);
foreach (['expenses' => ['paid_by' => 'Me'], 'personal_expenses' => ['done_by' => 'Me']] as $table => $more) {
    DB::table($table)->insert([...$more, 'user_id' => $user->id, 'date' => today(), 'amount' => 60, 'payment_method' => 'Cash', 'description' => 'Snacks at the fair, about', 'is_approximate' => true, 'created_at' => now(), 'updated_at' => now()]);
}
$mistake = Mistake::create([...$own(5), 'category_id' => MistakeCategory::query()->value('id') ?? MistakeCategory::create(['user_id' => $user->id, 'name' => 'Money'])->id, 'title' => 'Paid the bill too late', 'what_happened' => 'The bill was due on Friday', 'lesson_learned' => 'Set a reminder', 'severity' => 'High', 'status' => 'Open']);
Lesson::create([...$own(4), 'mistake_id' => $mistake->id, 'title' => 'Pay on the first day', 'lesson' => 'Bills are paid when they come', 'tags' => 'money']);
SavingsGoal::create(['user_id' => $user->id, 'name' => 'Laptop', 'target_amount' => 60000, 'target_date' => today()->addMonths(8)]);
foreach (['normal', 'personal'] as $type) {
    ExpenseStatement::create(['user_id' => $user->id, 'title' => 'All '.$type.' expenses of this year', 'type' => $type, 'period_type' => 'custom', 'start_date' => today()->startOfYear(), 'end_date' => today(), 'total_amount' => 4200]);
}
DailyRecord::updateOrCreate(['user_id' => $user->id, 'record_date' => today()->subDay()], []);
app(SpendingLimitService::class)->set($user->id, 'normal', 0, 'month', true, today()->startOfMonth(), 5000);
