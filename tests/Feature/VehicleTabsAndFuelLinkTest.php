<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FuelEntry;
use App\Models\OdometerReading;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CloudinaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class VehicleTabsAndFuelLinkTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function fuelEntry(User $user, ?Vehicle $vehicle, float $amount, string $station): FuelEntry
    {
        return FuelEntry::create([
            'user_id' => $user->id,
            'vehicle_id' => $vehicle?->id,
            'date' => '2026-12-01',
            'amount' => $amount,
            'litres' => 2,
            'price_per_litre' => $amount / 2,
            'payment_method' => 'UPI',
            'petrol_station' => $station,
        ]);
    }

    public function test_existing_vehicles_become_active_scooties(): void
    {
        $user = $this->createAdminUser();
        $vehicle = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+']);

        $vehicle->refresh();
        $this->assertSame('scooty', $vehicle->vehicle_type);
        $this->assertTrue($vehicle->is_active);
    }

    public function test_petrol_page_filters_by_vehicle_type_and_vehicle(): void
    {
        $user = $this->createAdminUser();
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'registration_number' => 'TN01AB1234', 'is_default' => true]);
        $pulsar = Vehicle::create(['user_id' => $user->id, 'name' => 'Pulsar', 'vehicle_type' => 'bike']);
        $this->fuelEntry($user, $pep, 100, 'Scooty Bunk');
        $this->fuelEntry($user, $pulsar, 300, 'Bike Bunk');

        $this->actingAs($user)->get(route('petrol.index', ['vehicle_type' => 'bike']))
            ->assertOk()
            ->assertSee('Bike Bunk')
            ->assertDontSee('Scooty Bunk')
            ->assertSee('₹300.00');

        $this->actingAs($user)->get(route('petrol.index', ['vehicle_type' => 'scooty', 'vehicle_id' => $pep->id]))
            ->assertOk()
            ->assertSee('TN01AB1234')
            ->assertSee('Scooty Bunk')
            ->assertDontSee('Bike Bunk');
    }

    public function test_petrol_page_filters_by_period_and_keeps_the_vehicle(): void
    {
        $this->travelTo('2026-12-21 10:00:00');
        $user = $this->createAdminUser();
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'is_default' => true]);
        $this->fuelEntry($user, $pep, 100, 'December Bunk')->update(['date' => '2026-12-05', 'odometer' => 1500]);
        $this->fuelEntry($user, $pep, 300, 'November Bunk')->update(['date' => '2026-11-10', 'odometer' => 1200]);

        $this->actingAs($user)->get(route('petrol.index', ['period' => 'last_month', 'vehicle_id' => $pep->id]))
            ->assertOk()
            ->assertSee('November Bunk')
            ->assertDontSee('December Bunk')
            ->assertSee('₹300.00')
            ->assertSee('1,500 km')
            ->assertSee('name="vehicle_id" value="'.$pep->id.'"', false);

        $this->actingAs($user)->get(route('petrol.index', ['period' => 'month']))
            ->assertOk()
            ->assertSee('December Bunk')
            ->assertDontSee('November Bunk');

        $this->actingAs($user)->get(route('petrol.index', ['search' => 'november']))
            ->assertOk()
            ->assertSee('November Bunk')
            ->assertDontSee('December Bunk');
    }

    public function test_inactive_vehicle_keeps_history_but_leaves_the_add_form(): void
    {
        $user = $this->createAdminUser();
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'is_default' => true]);
        $oldBike = Vehicle::create(['user_id' => $user->id, 'name' => 'Old Hero', 'vehicle_type' => 'bike']);
        $this->fuelEntry($user, $oldBike, 250, 'Hero Bunk');

        $this->actingAs($user)->post(route('vehicles.toggle-active', $oldBike))->assertRedirect();
        $this->assertFalse($oldBike->fresh()->is_active);

        $response = $this->actingAs($user)->get(route('petrol.index', ['vehicle_type' => 'bike']))->assertOk();
        $response->assertSee('Hero Bunk')->assertSee('(inactive)');
        $this->assertStringNotContainsString('value="'.$oldBike->id.'"', $this->addFormVehicleOptions($response->getContent()));

        $pep->update(['is_active' => false]);
        $this->assertSame($pep->id, Vehicle::defaultFor($user->id)->id, 'falls back to the default when nothing is active');
        $pep->update(['is_active' => true]);
        $this->assertSame($pep->id, Vehicle::defaultFor($user->id)->id);
    }

    public function test_vehicles_page_saves_type_and_shows_the_active_switch(): void
    {
        $user = $this->createAdminUser();

        $this->actingAs($user)->post(route('vehicles.store'), [
            'name' => 'Swift',
            'default_mileage_kmpl' => 18,
            'vehicle_type' => 'car',
            'registration_number' => 'TN09XY0001',
        ])->assertSessionHasNoErrors();

        $swift = Vehicle::query()->where('name', 'Swift')->sole();
        $this->assertSame('car', $swift->vehicle_type);
        $this->actingAs($user)->get(route('vehicles.index'))->assertOk()->assertSee('🚗', false)->assertSee('Swift');
        $this->actingAs($user)->get(route('vehicles.show', $swift))->assertOk()->assertSee('🚗 Swift', false)->assertSee('Make inactive');
        $this->actingAs($user)->get(route('odometer.index'))->assertOk();
    }

    public function test_vehicle_toggle_is_owner_only(): void
    {
        $owner = $this->createAdminUser();
        $vehicle = Vehicle::create(['user_id' => $owner->id, 'name' => 'Car', 'vehicle_type' => 'car']);

        $this->actingAs(User::factory()->create())->post(route('vehicles.toggle-active', $vehicle))->assertForbidden();
        $this->assertTrue($vehicle->fresh()->is_active);
    }

    public function test_petrol_expense_can_log_the_fuel_fill_in_the_same_save(): void
    {
        $user = $this->createAdminUser();
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'is_default' => true]);
        $petrol = ExpenseCategory::create(['user_id' => null, 'name' => 'Petrol']);

        $this->actingAs($user)->post(route('expenses.store'), [
            'amount' => 210,
            'date' => '2026-12-06',
            'time' => '08:30',
            'description' => 'Petrol fill',
            'payment_method' => 'UPI',
            'category_id' => $petrol->id,
            'log_fuel' => '1',
            'fuel_vehicle_id' => $pep->id,
            'fuel_litres' => 2,
            'fuel_odometer' => 15400,
            'fuel_station' => 'HP Bunk',
        ])->assertSessionHasNoErrors();

        $expense = Expense::query()->where('description', 'Petrol fill')->firstOrFail();
        $fuel = FuelEntry::query()->firstOrFail();
        $this->assertSame($expense->id, $fuel->expense_id);
        $this->assertSame($pep->id, $fuel->vehicle_id);
        $this->assertEquals(105.0, (float) $fuel->price_per_litre);
        $this->assertSame(15400, $fuel->odometer);
    }

    public function test_expense_without_fuel_logging_adds_no_petrol_entry(): void
    {
        $user = $this->createAdminUser();
        Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'is_default' => true]);

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 50,
            'date' => '2026-12-06',
            'description' => 'Tea',
            'payment_method' => 'Cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, FuelEntry::query()->count());
    }

    public function test_odometer_reading_keeps_several_photos(): void
    {
        $user = $this->createAdminUser();
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'is_default' => true]);
        $this->mock(CloudinaryService::class)->shouldReceive('upload')->twice()->andReturn('odometer/a.jpg', 'odometer/b.jpg');

        $this->actingAs($user)->post(route('odometer.store'), [
            'reading_type' => 'source',
            'odometer_km' => 15000,
            'reading_date' => '2026-12-06',
            'reading_time' => '09:00',
            'vehicle_id' => $pep->id,
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['odometer/a.jpg', 'odometer/b.jpg'], OdometerReading::query()->firstOrFail()->attachments->pluck('path')->all());
    }

    public function test_backfill_assigns_unlinked_petrol_to_pep_and_can_be_undone(): void
    {
        $user = $this->createAdminUser();
        $activa = Vehicle::create(['user_id' => $user->id, 'name' => 'Activa', 'is_default' => true]);
        $pep = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+']);
        $unlinked = $this->fuelEntry($user, null, 100, 'Old bunk');
        $linked = $this->fuelEntry($user, $activa, 200, 'Activa bunk');

        $migration = require database_path('migrations/2026_12_06_132254_assign_unlinked_petrol_entries_to_default_vehicle.php');
        $migration->up();

        $this->assertSame($pep->id, $unlinked->fresh()->vehicle_id);
        $this->assertSame($activa->id, $linked->fresh()->vehicle_id, 'rows that already had a vehicle stay as they were');
        $this->assertSame(1, AuditLog::query()->where('module', 'fuel')->where('action', 'data_fix')->count());

        $migration->down();

        $this->assertNull($unlinked->fresh()->vehicle_id);
        $this->assertSame($activa->id, $linked->fresh()->vehicle_id);
        $this->assertSame(0, AuditLog::query()->where('action', 'data_fix')->count());
    }

    private function addFormVehicleOptions(string $html): string
    {
        $start = strpos($html, 'id="petrol-vehicle"');

        return $start === false ? '' : substr($html, $start, (int) strpos($html, '</select>', $start) - $start);
    }
}
