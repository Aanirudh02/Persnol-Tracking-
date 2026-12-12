<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DailyRecord;
use App\Models\FuelEntry;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultipleVehiclesTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function vehicle(User $user, string $name, string $type, bool $isDefault = false, array $extra = []): Vehicle
    {
        return Vehicle::create(['user_id' => $user->id, 'name' => $name, 'vehicle_type' => $type, 'is_default' => $isDefault, 'default_mileage_kmpl' => 40, ...$extra]);
    }

    private function fill(User $user, ?Vehicle $vehicle, float $amount, ?int $odometer = null): FuelEntry
    {
        return FuelEntry::create([
            'user_id' => $user->id, 'vehicle_id' => $vehicle?->id, 'date' => '2026-12-01', 'amount' => $amount,
            'litres' => $amount / 100, 'price_per_litre' => 100, 'odometer' => $odometer, 'payment_method' => 'UPI',
        ]);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_12_091459_name_default_vehicle_scooty_pep_and_assign_its_records.php');
    }

    // ---------- Vehicles list: type tabs like the Petrol page ----------

    public function test_vehicle_list_has_type_tabs_with_counts_including_zero_and_filters_by_type(): void
    {
        $user = $this->adminUser();
        $this->vehicle($user, 'Scooty Pep+', 'scooty', true);
        $this->vehicle($user, 'Activa', 'scooty');
        $this->vehicle($user, 'Pulsar', 'bike');

        $this->actingAs($user)->get(route('vehicles.index'))
            ->assertOk()
            ->assertSeeInOrder(['All', 'Scooty', '(2)', 'Bike', '(1)', 'Car', '(0)'])
            ->assertSee('Activa')->assertSee('Pulsar')
            ->assertSee(route('vehicles.index', ['vehicle_type' => 'car']), false);

        $this->actingAs($user)->get(route('vehicles.index', ['vehicle_type' => 'bike']))
            ->assertOk()
            ->assertSee('Pulsar')
            ->assertDontSee('>Activa<', false)
            ->assertSee('+ Add bike');

        $this->actingAs($user)->get(route('vehicles.index', ['vehicle_type' => 'car']))
            ->assertOk()
            ->assertSee('No car yet.')
            ->assertSee('+ Add car')
            ->assertSee(route('vehicles.create', ['vehicle_type' => 'car']), false);
    }

    public function test_add_page_starts_on_the_type_of_the_tab(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->get(route('vehicles.create', ['vehicle_type' => 'car']))
            ->assertOk()
            ->assertSee('name="vehicle_type" value="car"', false);

        $this->actingAs($user)->get(route('vehicles.create', ['vehicle_type' => 'rocket']))
            ->assertOk()
            ->assertSee('name="vehicle_type" value="scooty"', false);
    }

    public function test_odometer_page_shows_every_type_and_an_empty_type_opens_add(): void
    {
        $user = $this->adminUser();
        $this->vehicle($user, 'Scooty Pep+', 'scooty', true);

        $this->actingAs($user)->get(route('odometer.index'))
            ->assertOk()
            ->assertSee('data-type-tab="bike"', false)
            ->assertSee('data-type-tab="car"', false)
            ->assertSee(route('vehicles.create', ['vehicle_type' => 'bike']), false);
    }

    // ---------- Each vehicle keeps its own odometer log ----------

    public function test_three_vehicles_keep_separate_cycles_readings_and_mileage(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', true);
        $bike = $this->vehicle($user, 'Pulsar', 'bike');
        $car = $this->vehicle($user, 'Swift', 'car');

        foreach ([[$pep, 35000], [$bike, 12000], [$car, 50000]] as [$vehicle, $km]) {
            $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => $km, 'reading_date' => '2026-12-01', 'vehicle_id' => $vehicle->id])->assertSessionHasNoErrors();
        }
        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'ending', 'odometer_km' => 12090, 'reading_date' => '2026-12-02', 'vehicle_id' => $bike->id, 'manual_litres' => 2, 'manual_fuel_cost' => 200])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'intermediate', 'odometer_km' => 35020, 'reading_date' => '2026-12-02', 'vehicle_id' => $pep->id])->assertSessionHasNoErrors();

        $this->assertSame('completed', OdometerGroup::where('vehicle_id', $bike->id)->sole()->status);
        $this->assertEquals(45, (float) OdometerGroup::where('vehicle_id', $bike->id)->sole()->calculated_mileage);
        $this->assertSame('active', OdometerGroup::activeFor($user->id, $pep->id)->status);
        $this->assertSame('active', OdometerGroup::activeFor($user->id, $car->id)->status);
        $this->assertSame(2, OdometerReading::where('vehicle_id', $pep->id)->count());
        $this->assertEquals(20, (float) OdometerReading::where('vehicle_id', $pep->id)->where('reading_type', 'intermediate')->sole()->distance_km);

        // A reading below the Pep+'s last one is refused even though the car is far ahead
        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'intermediate', 'odometer_km' => 35010, 'reading_date' => '2026-12-03', 'vehicle_id' => $pep->id])->assertSessionHasErrors('odometer_km');

        $this->actingAs($user)->get(route('vehicles.show', $bike))->assertOk()->assertSee('12,000 → 12,090');
        $this->actingAs($user)->get(route('vehicles.index'))->assertOk()->assertSee('35,020 km')->assertSee('12,090 km')->assertSee('50,000 km');
    }

    public function test_a_cycle_only_links_petrol_fills_of_its_own_vehicle(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', true);
        $bike = $this->vehicle($user, 'Pulsar', 'bike');
        $bikeFill = $this->fill($user, $bike, 300);
        $oldFill = $this->fill($user, null, 250);
        $otherUsersFill = $this->fill(User::factory()->create(), null, 999);

        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $pep->id, 'start_fuel_entry_id' => $bikeFill->id])
            ->assertSessionHasErrors(['start_fuel_entry_id' => 'Pick a petrol fill of this vehicle.']);
        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $pep->id, 'start_fuel_entry_id' => $otherUsersFill->id])
            ->assertSessionHasErrors('start_fuel_entry_id');
        $this->assertSame(0, OdometerGroup::count());

        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $pep->id, 'start_fuel_entry_id' => $oldFill->id])
            ->assertSessionHasNoErrors();
        $group = OdometerGroup::sole();

        $this->actingAs($user)->put(route('odometer.groups.update', $group), ['title' => 'Week', 'end_fuel_entry_id' => $bikeFill->id])
            ->assertSessionHasErrors('end_fuel_entry_id');
        $this->assertNull($group->fresh()->end_fuel_entry_id);
    }

    public function test_a_cycle_cannot_be_moved_to_someone_elses_vehicle(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', true);
        $strangersCar = $this->vehicle(User::factory()->create(), 'Not mine', 'car');

        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $strangersCar->id])
            ->assertSessionHasErrors(['vehicle_id' => 'Pick one of your vehicles.']);

        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $pep->id])->assertSessionHasNoErrors();
        $group = OdometerGroup::sole();
        $this->actingAs($user)->put(route('odometer.groups.update', $group), ['title' => 'Week', 'vehicle_id' => $strangersCar->id])->assertSessionHasErrors('vehicle_id');
        $this->assertSame($pep->id, $group->fresh()->vehicle_id);
    }

    public function test_a_new_petrol_fill_made_from_a_cycle_goes_on_the_existing_day_record(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', true);
        $this->actingAs($user)->post(route('odometer.store'), ['reading_type' => 'source', 'odometer_km' => 1000, 'reading_date' => '2026-12-01', 'vehicle_id' => $pep->id])->assertSessionHasNoErrors();
        $group = OdometerGroup::sole();
        $existing = DailyRecord::forUserOnDate($user->id, '2026-12-05');

        $this->actingAs($user)->put(route('odometer.groups.update', $group), [
            'title' => 'Week', 'fuel_action' => 'create_new', 'new_fuel_litres' => 2, 'new_fuel_amount' => 210, 'new_fuel_date' => '2026-12-05',
        ])->assertSessionHasNoErrors();

        $fill = FuelEntry::sole();
        $this->assertSame($existing->id, $fill->daily_record_id);
        $this->assertSame($pep->id, $fill->vehicle_id);
    }

    public function test_analytics_loads_with_petrol_fills_of_several_vehicles(): void
    {
        $user = $this->adminUser();
        $this->fill($user, $this->vehicle($user, 'Scooty Pep+', 'scooty', true), 300);
        $this->fill($user, $this->vehicle($user, 'Pulsar', 'bike'), 500);

        $this->actingAs($user)->get(route('analytics.index'))->assertOk();
    }

    // ---------- Data fix: the default vehicle becomes "Scooty Pep+" ----------

    public function test_migration_on_production_shaped_data_only_renames_tvs_pep_and_changes_no_totals(): void
    {
        $user = User::factory()->create();
        $pep = $this->vehicle($user, 'TVS Pep+', 'scooty', true, ['make' => 'TVS', 'model' => 'Pep+']);
        $this->fill($user, $pep, 300, 35000);
        $this->fill($user, $pep, 250, 35200);
        $group = OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $pep->id, 'title' => 'Week', 'status' => 'active', 'start_odometer' => 35000]);
        OdometerReading::create(['user_id' => $user->id, 'vehicle_id' => $pep->id, 'odometer_group_id' => $group->id, 'reading_type' => 'source', 'odometer_km' => 35000, 'reading_date' => '2026-12-01', 'distance_km' => 0]);
        $before = [FuelEntry::sum('amount'), FuelEntry::sum('litres'), OdometerReading::sum('odometer_km'), DB::table('fuel_entries')->pluck('vehicle_id')->all()];

        $this->migration()->up();

        $this->assertSame('Scooty Pep+', $pep->fresh()->name);
        $this->assertSame('scooty', $pep->fresh()->vehicle_type);
        $this->assertSame(1, Vehicle::count());
        $this->assertSame($before, [FuelEntry::sum('amount'), FuelEntry::sum('litres'), OdometerReading::sum('odometer_km'), DB::table('fuel_entries')->pluck('vehicle_id')->all()]);
        $this->assertSame(1, AuditLog::where('action', 'data_fix')->count());

        $this->migration()->down();
        $this->assertSame('TVS Pep+', $pep->fresh()->name);
        $this->assertSame(0, AuditLog::where('action', 'data_fix')->count());
    }

    public function test_migration_on_local_shaped_data_names_the_scooter_and_gives_it_every_loose_record(): void
    {
        $user = User::factory()->create();
        $scooter = $this->vehicle($user, 'Scooter', 'scooty', true, ['make' => 'TVS', 'model' => 'Pep+']);
        $bike = $this->vehicle($user, 'Pulsar', 'bike');
        $bikeFill = $this->fill($user, $bike, 400);
        $looseFill = $this->fill($user, null, 300);
        $looseGroup = OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => null, 'title' => 'Old', 'status' => 'completed', 'start_odometer' => 100]);
        $looseReading = OdometerReading::create(['user_id' => $user->id, 'vehicle_id' => null, 'odometer_group_id' => $looseGroup->id, 'reading_type' => 'source', 'odometer_km' => 100, 'reading_date' => '2026-10-01', 'distance_km' => 0]);
        $tripId = DB::table('scooter_trips')->insertGetId(['user_id' => $user->id, 'date' => '2026-10-01', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $totalBefore = FuelEntry::sum('amount');

        $this->migration()->up();

        $this->assertSame('Scooty Pep+', $scooter->fresh()->name);
        $this->assertSame('Pulsar', $bike->fresh()->name);
        $this->assertSame($scooter->id, $looseFill->fresh()->vehicle_id);
        $this->assertSame($bike->id, $bikeFill->fresh()->vehicle_id);
        $this->assertSame($scooter->id, $looseGroup->fresh()->vehicle_id);
        $this->assertSame($scooter->id, $looseReading->fresh()->vehicle_id);
        $this->assertSame($scooter->id, (int) DB::table('scooter_trips')->where('id', $tripId)->value('vehicle_id'));
        $this->assertEquals($totalBefore, FuelEntry::sum('amount'));

        // Running it again changes nothing
        $auditCount = AuditLog::count();
        $this->migration()->up();
        $this->assertSame($auditCount, AuditLog::count());

        $this->migration()->down();
        $this->assertSame('Scooter', $scooter->fresh()->name);
        $this->assertNull($looseFill->fresh()->vehicle_id);
        $this->assertNull($looseReading->fresh()->vehicle_id);
        $this->assertSame($bike->id, $bikeFill->fresh()->vehicle_id);
    }

    public function test_migration_keeps_a_custom_name_and_creates_a_pep_only_for_loose_records(): void
    {
        $named = User::factory()->create();
        $mine = $this->vehicle($named, 'Blue beauty', 'scooty', true);
        $this->fill($named, null, 100);

        $noVehicle = User::factory()->create();
        $this->fill($noVehicle, null, 200);

        User::factory()->create();

        $this->migration()->up();

        $this->assertSame('Blue beauty', $mine->fresh()->name);
        $this->assertSame($mine->id, FuelEntry::where('user_id', $named->id)->sole()->vehicle_id);

        $created = Vehicle::where('user_id', $noVehicle->id)->sole();
        $this->assertSame('Scooty Pep+', $created->name);
        $this->assertTrue((bool) $created->is_default);
        $this->assertSame($created->id, FuelEntry::where('user_id', $noVehicle->id)->sole()->vehicle_id);
        $this->assertSame(2, Vehicle::count());

        $this->migration()->down();
        $this->assertSame(1, Vehicle::count());
        $this->assertNull(FuelEntry::where('user_id', $noVehicle->id)->sole()->vehicle_id);
    }
}
