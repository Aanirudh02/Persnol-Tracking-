<?php

namespace Tests\Feature;

use App\Models\FuelEntry;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vehicles: a compact list, one page per vehicle (details, fuel fills, odometer cycles, mileage
 * history) and separate Add / Edit pages in the .xf style.
 */
class VehiclePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_mileage_last_odometer_and_badges(): void
    {
        $user = $this->adminUser();
        $scooty = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'make' => 'TVS', 'model' => 'Pep+', 'year' => 2006, 'vehicle_type' => 'scooty', 'default_mileage_kmpl' => 40, 'is_default' => true]);
        $bike = Vehicle::create(['user_id' => $user->id, 'name' => 'Old bike', 'vehicle_type' => 'bike', 'default_mileage_kmpl' => 50, 'is_active' => false]);
        $this->fill($user, $scooty, '2026-12-01', 35000, 2);
        $this->reading($user, $scooty, 35509);

        $this->actingAs($user)->get(route('vehicles.index'))
            ->assertOk()
            ->assertSeeInOrder(['TVS Pep+', 'Default', 'Active', 'TVS · Pep+ · 2006', '40', 'km/L', 'Last odometer', '35,509 km'])
            ->assertSeeInOrder(['Old bike', 'Inactive'])
            ->assertSee(route('vehicles.show', $scooty), false)
            ->assertSee(route('vehicles.create'), false)
            ->assertDontSee('name="default_mileage_kmpl"', false);

        $this->assertNotNull($bike);
    }

    public function test_add_page_saves_and_opens_the_vehicle_page(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->get(route('vehicles.create'))
            ->assertOk()
            ->assertSee('class="xf"', false)
            ->assertSee('data-xf-keys', false)
            ->assertSee('data-pick-for="vehicle_type"', false);

        $response = $this->actingAs($user)->post(route('vehicles.store'), [
            'name' => 'Swift', 'vehicle_type' => 'car', 'default_mileage_kmpl' => 18, 'is_default' => '0',
        ]);

        $swift = Vehicle::query()->where('name', 'Swift')->sole();
        $response->assertRedirect(route('vehicles.show', $swift));
        $this->assertSame('car', $swift->vehicle_type);
        $this->assertFalse($swift->is_default);
    }

    public function test_vehicle_page_shows_details_fills_cycles_and_mileage_history(): void
    {
        $user = $this->adminUser();
        $vehicle = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'registration_number' => 'TN01AB1234', 'vehicle_type' => 'scooty', 'default_mileage_kmpl' => 40, 'is_default' => true]);
        $other = Vehicle::create(['user_id' => $user->id, 'name' => 'Swift', 'vehicle_type' => 'car', 'default_mileage_kmpl' => 18]);
        $this->fill($user, $vehicle, '2026-11-01', 1000, 2);
        $this->fill($user, $vehicle, '2026-11-10', 1090, 2, 'Indian Oil Adyar');
        $this->fill($user, $other, '2026-11-11', 5000, 30, 'Swift bunk');
        OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'title' => 'November cycle', 'status' => 'completed', 'start_odometer' => 1000, 'end_odometer' => 1090, 'total_km' => 90, 'total_litres' => 2, 'calculated_mileage' => 45, 'cost_per_km' => 2.22]);
        OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $other->id, 'title' => 'Swift trip', 'status' => 'active', 'start_odometer' => 5000]);

        $this->actingAs($user)->get(route('vehicles.show', $vehicle))
            ->assertOk()
            ->assertSee('TN01AB1234')
            ->assertSee('Indian Oil Adyar')
            ->assertDontSee('Swift bunk')
            ->assertSee('November cycle')
            ->assertDontSee('Swift trip')
            ->assertSeeInOrder(['Mileage history', '1,000 → 1,090', '90', '2.00', '45 km/L'])
            ->assertSee(route('vehicles.edit', $vehicle), false);
    }

    public function test_edit_page_updates_and_returns_to_the_vehicle(): void
    {
        $user = $this->adminUser();
        $vehicle = Vehicle::create(['user_id' => $user->id, 'name' => 'Pep', 'vehicle_type' => 'scooty', 'default_mileage_kmpl' => 40]);

        $this->actingAs($user)->get(route('vehicles.edit', $vehicle))->assertOk()->assertSee('value="Pep"', false)->assertSee('Update vehicle');

        $this->actingAs($user)->put(route('vehicles.update', $vehicle), [
            'name' => 'TVS Pep+', 'vehicle_type' => 'bike', 'default_mileage_kmpl' => 42, 'is_default' => '1',
        ])->assertRedirect(route('vehicles.show', $vehicle));

        $vehicle->refresh();
        $this->assertSame('TVS Pep+', $vehicle->name);
        $this->assertSame('bike', $vehicle->vehicle_type);
        $this->assertTrue($vehicle->is_default);
    }

    public function test_each_fill_of_a_vehicle_opens_a_page_that_works(): void
    {
        $user = $this->adminUser();
        $vehicle = Vehicle::create(['user_id' => $user->id, 'name' => 'TVS Pep+', 'vehicle_type' => 'scooty']);
        $this->fill($user, $vehicle, '2026-12-01', 35000, 2);
        $fillUrl = route('petrol.edit', FuelEntry::query()->sole());

        $this->actingAs($user)->get(route('vehicles.show', $vehicle))->assertOk()->assertSee($fillUrl, false);
        $this->actingAs($user)->get($fillUrl)->assertOk();
    }

    public function test_another_users_vehicle_cannot_be_opened_or_edited(): void
    {
        $vehicle = Vehicle::create(['user_id' => $this->adminUser()->id, 'name' => 'Mine', 'vehicle_type' => 'car']);
        $stranger = $this->adminUser();

        $this->actingAs($stranger)->get(route('vehicles.show', $vehicle))->assertForbidden();
        $this->actingAs($stranger)->get(route('vehicles.edit', $vehicle))->assertForbidden();
    }

    private function fill(User $user, Vehicle $vehicle, string $date, int $odometer, float $litres, string $station = 'Bunk'): FuelEntry
    {
        return FuelEntry::create([
            'user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'date' => $date, 'amount' => 200, 'litres' => $litres,
            'price_per_litre' => round(200 / $litres, 2), 'odometer' => $odometer, 'payment_method' => 'UPI', 'petrol_station' => $station,
        ]);
    }

    private function reading(User $user, Vehicle $vehicle, float $km): OdometerReading
    {
        $group = OdometerGroup::create(['user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'title' => 'Cycle', 'status' => 'active', 'start_odometer' => $km]);

        return OdometerReading::create([
            'user_id' => $user->id, 'vehicle_id' => $vehicle->id, 'odometer_group_id' => $group->id,
            'reading_type' => 'source', 'odometer_km' => $km, 'reading_date' => '2026-12-05',
        ]);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }
}
