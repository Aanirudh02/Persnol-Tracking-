<?php

namespace Tests\Feature;

use App\Models\FuelEntry;
use App\Models\Role;
use App\Models\ScooterTrip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Maps\MapProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripsPerVehicleTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin']);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function vehicle(User $user, string $name, string $type, float $mileage, array $extra = []): Vehicle
    {
        return Vehicle::create(['user_id' => $user->id, 'name' => $name, 'vehicle_type' => $type, 'default_mileage_kmpl' => $mileage, 'fuel_type' => 'Petrol', ...$extra]);
    }

    private function trip(User $user, ?Vehicle $vehicle, float $km, int $minutes = 10, float $litres = 0.25, float $cost = 25): ScooterTrip
    {
        return ScooterTrip::create([
            'user_id' => $user->id, 'vehicle_id' => $vehicle?->id, 'title' => 'Ride', 'date' => '2026-12-10',
            'from_label' => 'Home', 'to_label' => 'Office', 'status' => 'completed', 'distance_km' => $km,
            'duration_minutes' => $minutes, 'estimated_litres' => $litres, 'estimated_fuel_cost' => $cost,
        ]);
    }

    private function fill(User $user, ?Vehicle $vehicle, ?int $odometer, float $price = 100, string $date = '2026-12-01'): FuelEntry
    {
        return FuelEntry::create([
            'user_id' => $user->id, 'vehicle_id' => $vehicle?->id, 'date' => $date, 'amount' => 200,
            'litres' => 2, 'price_per_litre' => $price, 'odometer' => $odometer, 'payment_method' => 'UPI',
        ]);
    }

    public function test_trips_page_has_type_and_vehicle_tabs_and_totals_follow_the_selected_vehicle(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $pulsar = $this->vehicle($user, 'Pulsar', 'bike', 35);
        $this->trip($user, $pep, 10, 20);
        $this->trip($user, null, 4, 8); // no vehicle: belongs to the default vehicle
        $this->trip($user, $pulsar, 30, 45);

        $this->actingAs($user)->get(route('scooter.index'))
            ->assertOk()
            ->assertSeeInOrder(['All', 'Scooty', '(1)', 'Bike', '(1)', 'Car', '(0)'])
            ->assertViewHas('totalDistance', 44.0)
            ->assertViewHas('totalTrips', 3);

        $this->actingAs($user)->get(route('scooter.index', ['vehicle_type' => 'bike']))
            ->assertOk()
            ->assertViewHas('totalDistance', 30.0)
            ->assertViewHas('totalTrips', 1)
            ->assertViewHas('totalDuration', 45)
            ->assertSee('All Bike');

        $this->actingAs($user)->get(route('scooter.index', ['vehicle_id' => $pep->id]))
            ->assertOk()
            ->assertViewHas('totalDistance', 14.0)
            ->assertViewHas('totalTrips', 2)
            ->assertViewHas('trips', fn ($trips) => $trips->total() === 2)
            ->assertSee(route('scooter.plan', ['vehicle_id' => $pep->id, 'vehicle_type' => 'scooty']));
    }

    public function test_latest_odometer_is_the_selected_vehicles_own_not_the_highest_of_any_vehicle(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $pulsar = $this->vehicle($user, 'Pulsar', 'bike', 35);
        $this->fill($user, $pep, 12500);
        $this->fill($user, $pulsar, 48000);

        $this->actingAs($user)->get(route('scooter.index', ['vehicle_id' => $pep->id]))
            ->assertOk()
            ->assertViewHas('odometerByVehicle', fn ($rows) => $rows->count() === 1 && $rows->first()['km'] === 12500.0)
            ->assertSee('12,500')
            ->assertDontSee('48,000');

        // All vehicles: one line per vehicle
        $this->actingAs($user)->get(route('scooter.index'))
            ->assertOk()
            ->assertSee('12,500 km')
            ->assertSee('48,000 km');
    }

    public function test_a_vehicle_with_no_readings_shows_no_odometer_instead_of_zero(): void
    {
        $user = $this->adminUser();
        $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $car = $this->vehicle($user, 'Swift', 'car', 15);

        $this->actingAs($user)->get(route('scooter.index', ['vehicle_id' => $car->id]))
            ->assertOk()
            ->assertSee('No odometer reading or fill yet');
    }

    public function test_planner_starts_on_the_vehicle_chosen_on_the_tabs_and_lists_only_active_vehicles(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $pulsar = $this->vehicle($user, 'Pulsar', 'bike', 35);
        $this->vehicle($user, 'Old Splendor', 'bike', 60, ['is_active' => false]);
        $this->fill($user, $pulsar, 48000, 105);

        $this->actingAs($user)->get(route('scooter.plan'))
            ->assertOk()
            ->assertViewHas('defaultVehicle', fn (Vehicle $vehicle) => $vehicle->is($pep))
            ->assertDontSee('Old Splendor');

        $this->actingAs($user)->get(route('scooter.plan', ['vehicle_id' => $pulsar->id]))
            ->assertOk()
            ->assertViewHas('defaultVehicle', fn (Vehicle $vehicle) => $vehicle->is($pulsar))
            ->assertViewHas('vehicleFacts', fn (array $facts) => $facts[$pulsar->id]['price'] === 105.0 && $facts[$pulsar->id]['odometer'] === 48000.0)
            ->assertSee('value="Bike ride"', false);

        $this->actingAs($user)->get(route('scooter.plan', ['vehicle_type' => 'bike']))
            ->assertOk()
            ->assertViewHas('defaultVehicle', fn (Vehicle $vehicle) => $vehicle->is($pulsar));
    }

    public function test_logged_trip_uses_that_vehicles_own_mileage_and_fuel_price(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $pulsar = $this->vehicle($user, 'Pulsar', 'bike', 25);
        $this->fill($user, $pep, 12000, 100);
        $this->fill($user, $pulsar, 48000, 110);

        $this->mock(MapProviderInterface::class)->shouldReceive('routeDistanceKm')->andReturn(50.0);

        $this->actingAs($user)->post(route('scooter.plan.store'), [
            'from_label' => 'Home', 'to_label' => 'Office',
            'start_latitude' => 11.01, 'start_longitude' => 77.01, 'end_latitude' => 11.03, 'end_longitude' => 77.03,
            'vehicle_id' => $pulsar->id, 'date' => now()->subDay()->toDateString(), 'start_time' => '09:00', 'end_time' => '09:30',
        ])->assertRedirect(route('scooter.index'));

        $trip = ScooterTrip::latest('id')->first();
        $this->assertSame($pulsar->id, $trip->vehicle_id);
        $this->assertSame('Bike ride', $trip->title);
        $this->assertEquals(2.0, $trip->estimated_litres);   // 50 km ÷ 25 km/L
        $this->assertEquals(220.0, $trip->estimated_fuel_cost); // 2 L × ₹110
    }

    public function test_a_new_vehicle_with_no_fills_is_priced_with_the_latest_fill_of_the_same_fuel(): void
    {
        $user = $this->adminUser();
        $pep = $this->vehicle($user, 'Scooty Pep+', 'scooty', 40, ['is_default' => true]);
        $newBike = $this->vehicle($user, 'Pulsar', 'bike', 25);
        $dieselCar = $this->vehicle($user, 'Innova', 'car', 12, ['fuel_type' => 'Diesel']);
        $this->fill($user, $pep, 12000, 102, '2026-12-01');
        $this->fill($user, $dieselCar, 5000, 90, '2026-12-05');

        $this->assertSame(102.0, $newBike->latestFuelPrice());
        $this->assertSame(90.0, $dieselCar->latestFuelPrice());
        $this->assertSame(102.0, $pep->latestFuelPrice());
    }
}
