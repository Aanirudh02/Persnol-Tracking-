<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Maps\OsmMapProvider;
use Carbon\Carbon;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A list asks the database the same number of times, however long it is.
 */
class ListSpeedTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
    }

    public function test_a_longer_expense_list_asks_the_database_no_more_often(): void
    {
        // A person who is not Admin: the edit window is looked at for their rows
        $this->user->roles()->sync([Role::query()->firstOrCreate(['name' => 'User'])->id]);
        $this->expense();
        $short = $this->queriesFor(route('expenses.index'));

        foreach (range(1, 5) as $number) {
            $this->expense();
        }

        $this->assertLessThanOrEqual($short, $this->queriesFor(route('expenses.index')));
    }

    public function test_more_vehicles_do_not_ask_the_database_more_often(): void
    {
        $this->vehicle('Scooty');
        $one = $this->queriesFor(route('odometer.index'));

        $this->vehicle('Bike');
        $this->vehicle('Car');

        $this->assertLessThanOrEqual($one, $this->queriesFor(route('odometer.index')));
    }

    public function test_every_vehicle_keeps_its_own_last_reading_cycle_and_jump_limit(): void
    {
        $scooty = $this->vehicle('Scooty');
        $car = $this->vehicle('Car', ['tank_capacity_litres' => 30, 'default_mileage_kmpl' => 15]);
        $idle = $this->vehicle('Bike');
        foreach ([[100, 40, '2026-12-01'], [140, 50, '2026-12-02'], [200, 60, '2026-12-03']] as [$km, $leg, $date]) {
            $this->reading($scooty, $km, $date, $leg);
        }
        // Typed later, but older: it is not the last one
        $this->reading($scooty, 90, '2026-11-30', 0);
        $this->reading($car, 5000, '2026-12-04', 10);
        OdometerGroup::query()->create(['user_id' => $this->user->id, 'vehicle_id' => $car->id, 'title' => 'Car cycle', 'status' => 'active', 'start_date' => '2026-12-04', 'start_odometer' => 5000]);

        $snapshots = $this->get(route('odometer.index'))->assertOk()->viewData('vehicleSnapshots');

        $this->assertSame([200.0, '03 Dec 2026', false, null, 250.0], $this->facts($snapshots[$scooty->id]));
        $this->assertSame([5000.0, '04 Dec 2026', true, 'Car cycle', 450.0], $this->facts($snapshots[$car->id]));
        $this->assertSame([null, null, false, null, 300.0], $this->facts($snapshots[$idle->id]));
    }

    public function test_a_breakdown_that_matches_the_amount_with_gst_gives_no_warning(): void
    {
        $bill = $this->expense(['amount' => 100, 'gst_amount' => 18]);
        $this->expense(['amount' => 118, 'parent_id' => $bill->id]);

        $this->get(route('expenses.show', $bill))->assertOk()->assertSee('₹118.00')->assertDontSee('Breakdown does not match');
    }

    public function test_the_places_of_old_trips_are_found_in_any_case_on_postgres(): void
    {
        DB::connection()->setQueryGrammar(new PostgresGrammar(DB::connection()));
        $search = fn () => (fn () => $this->searchHistoryPlaces('office'))->call(new OsmMapProvider);

        $queries = DB::pretend($search);

        $this->assertStringContainsString('"stops"::text ilike', $queries[0]['query']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function expense(array $attributes = []): Expense
    {
        return Expense::query()->create(['user_id' => $this->user->id, 'date' => '2026-12-10', 'amount' => 100, 'description' => 'Lunch', 'payment_method' => 'Cash', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function vehicle(string $name, array $attributes = []): Vehicle
    {
        return Vehicle::query()->create(['user_id' => $this->user->id, 'name' => $name, ...$attributes]);
    }

    private function reading(Vehicle $vehicle, float $km, string $date, float $leg): void
    {
        $done = OdometerGroup::query()->firstOrCreate(['user_id' => $this->user->id, 'vehicle_id' => $vehicle->id, 'status' => 'completed'], ['title' => 'Done', 'start_date' => $date, 'start_odometer' => $km]);
        OdometerReading::query()->create(['user_id' => $this->user->id, 'odometer_group_id' => $done->id, 'vehicle_id' => $vehicle->id, 'odometer_km' => $km, 'distance_km' => $leg, 'reading_date' => $date, 'reading_type' => 'destination']);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<int, mixed>
     */
    private function facts(array $snapshot): array
    {
        return [$snapshot['last_km'], $snapshot['last_date'], $snapshot['has_active_cycle'], $snapshot['active_title'], $snapshot['jump_limit']];
    }

    private function queriesFor(string $address): int
    {
        cache()->flush();
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($address)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
