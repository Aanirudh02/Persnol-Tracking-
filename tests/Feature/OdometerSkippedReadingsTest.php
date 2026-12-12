<?php

namespace Tests\Feature;

use App\Models\FuelEntry;
use App\Models\OdometerGroup;
use App\Models\OdometerReading;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OdometerSkippedReadingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Vehicle $scooter;

    private Vehicle $bike;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin']);
        $this->user->roles()->syncWithoutDetaching([$role->id]);

        $this->scooter = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Scooter', 'is_default' => true, 'default_mileage_kmpl' => 45]);
        $this->bike = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Bike', 'is_default' => false, 'default_mileage_kmpl' => 40]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function postReading(Vehicle $vehicle, string $type, float $km, string $date, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user)->post(route('odometer.store'), [
            'reading_type' => $type,
            'odometer_km' => $km,
            'reading_date' => $date,
            'reading_time' => '09:00',
            'vehicle_id' => $vehicle->id,
            ...$extra,
        ]);
    }

    /**
     * Scooter cycle: 35,450 → 35,480 → 35,509, still active.
     */
    private function scooterCycleUpTo35509(): OdometerGroup
    {
        $this->postReading($this->scooter, 'source', 35450, '2026-11-01')->assertSessionHasNoErrors();
        $this->postReading($this->scooter, 'intermediate', 35480, '2026-11-02')->assertSessionHasNoErrors();
        $this->postReading($this->scooter, 'intermediate', 35509, '2026-11-03')->assertSessionHasNoErrors();

        return OdometerGroup::activeFor($this->user->id, $this->scooter->id);
    }

    public function test_an_unusually_large_jump_asks_whether_readings_were_skipped_and_saves_nothing(): void
    {
        $this->scooterCycleUpTo35509();

        $this->postReading($this->scooter, 'intermediate', 36689, '2026-11-20')
            ->assertSessionHasErrors(['cycle_choice' => 'That is 1,180.0 km since the last reading (35,509.0 km). Did you skip readings? Pick Start new cycle or Continue this cycle.']);

        $this->assertSame(3, OdometerReading::count());
        $this->assertSame(1, OdometerGroup::count());
    }

    public function test_start_new_cycle_keeps_the_gap_untracked_in_every_cycle(): void
    {
        $oldCycle = $this->scooterCycleUpTo35509();

        $this->postReading($this->scooter, 'intermediate', 36689, '2026-11-20', ['cycle_choice' => 'new'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'The 1,180.0 km since the last reading (35,509.0 km) stay untracked'));

        $oldCycle->refresh();
        $this->assertSame('completed', $oldCycle->status);
        $this->assertEquals(35509, (float) $oldCycle->end_odometer);
        $this->assertEquals(59, (float) $oldCycle->total_km);

        $newCycle = OdometerGroup::activeFor($this->user->id, $this->scooter->id);
        $this->assertNotSame($oldCycle->id, $newCycle->id);
        $this->assertEquals(36689, (float) $newCycle->start_odometer);
        $this->assertSame('source', $newCycle->readings->first()->reading_type);
        $this->assertEquals(0, (float) $newCycle->readings->first()->distance_km);

        $this->postReading($this->scooter, 'ending', 36729, '2026-11-22', ['manual_litres' => 1, 'manual_fuel_cost' => 100])->assertSessionHasNoErrors();
        $newCycle->refresh();
        $this->assertEquals(40, (float) $newCycle->total_km);
        $this->assertEquals(40, (float) $newCycle->calculated_mileage);
        $this->assertEquals(2.5, (float) $newCycle->cost_per_km);

        $this->assertEquals(99, (float) OdometerGroup::sum('total_km'));
        $this->assertSame([$newCycle->id => 1180.0], OdometerGroup::untrackedKmBefore(OdometerGroup::all()));

        $this->actingAs($this->user)->get(route('vehicles.show', $this->scooter))
            ->assertOk()
            ->assertSee('1,180.0 km untracked (skipped readings)')
            ->assertSee('1,180.0 km untracked before');
    }

    public function test_the_switch_on_an_ending_reading_starts_a_new_cycle_from_that_refuel(): void
    {
        $oldCycle = $this->scooterCycleUpTo35509();
        $fill = FuelEntry::create([
            'user_id' => $this->user->id, 'vehicle_id' => $this->scooter->id, 'date' => '2026-11-20',
            'amount' => 500, 'litres' => 5, 'price_per_litre' => 100, 'odometer' => 36689, 'payment_method' => 'UPI',
        ]);

        $this->postReading($this->scooter, 'ending', 36689, '2026-11-20', ['start_new_cycle' => '1', 'end_fuel_entry_id' => $fill->id])
            ->assertSessionHasNoErrors();

        $oldCycle->refresh();
        $this->assertSame('completed', $oldCycle->status);
        $this->assertNull($oldCycle->end_fuel_entry_id);
        $this->assertNull($oldCycle->calculated_mileage);

        $newCycle = OdometerGroup::activeFor($this->user->id, $this->scooter->id);
        $this->assertSame($fill->id, $newCycle->start_fuel_entry_id);
        $this->assertEquals(36689, (float) $newCycle->start_odometer);
        $this->assertSame('New cycle (skipped readings)', $newCycle->readings->first()->trip_name);
    }

    public function test_continue_this_cycle_counts_the_jump_in_the_current_cycle(): void
    {
        $cycle = $this->scooterCycleUpTo35509();

        $this->postReading($this->scooter, 'intermediate', 36689, '2026-11-20', ['cycle_choice' => 'continue'])
            ->assertSessionHasNoErrors();

        $this->assertSame($cycle->id, OdometerGroup::activeFor($this->user->id, $this->scooter->id)->id);
        $this->assertEquals(1180, (float) OdometerReading::latest('id')->first()->distance_km);
        $this->assertSame(1, OdometerGroup::count());
    }

    public function test_small_jumps_and_source_readings_never_ask(): void
    {
        $this->scooterCycleUpTo35509();

        $this->postReading($this->scooter, 'intermediate', 35600, '2026-11-04')->assertSessionHasNoErrors();
        $this->postReading($this->scooter, 'source', 40000, '2026-11-05')->assertSessionHasNoErrors();

        $this->assertSame(2, OdometerGroup::count());
    }

    public function test_cycles_and_the_jump_limit_are_per_vehicle(): void
    {
        $this->scooter->update(['tank_capacity_litres' => 5]);
        $this->assertEquals(225, OdometerReading::unusualJumpKm($this->user->id, $this->scooter));

        $this->postReading($this->bike, 'source', 1000, '2026-11-01')->assertSessionHasNoErrors();
        foreach ([1020, 1045, 1060, 1090] as $day => $km) {
            $this->postReading($this->bike, 'intermediate', $km, '2026-11-0'.($day + 2))->assertSessionHasNoErrors();
        }
        $this->assertEquals(150, OdometerReading::unusualJumpKm($this->user->id, $this->bike));
        $bikeCycle = OdometerGroup::activeFor($this->user->id, $this->bike->id);

        $this->scooterCycleUpTo35509();
        $this->postReading($this->scooter, 'intermediate', 35740, '2026-11-10')->assertSessionHasErrors('cycle_choice');
        $this->postReading($this->scooter, 'intermediate', 35730, '2026-11-10')->assertSessionHasNoErrors();

        $this->postReading($this->bike, 'intermediate', 1250, '2026-11-12')->assertSessionHasErrors('cycle_choice');
        $this->postReading($this->scooter, 'intermediate', 36900, '2026-11-20', ['start_new_cycle' => '1'])->assertSessionHasNoErrors();

        $this->assertSame($bikeCycle->id, OdometerGroup::activeFor($this->user->id, $this->bike->id)->id);
        $this->assertSame('active', $bikeCycle->fresh()->status);
        $this->assertSame([], OdometerGroup::untrackedKmBefore(OdometerGroup::where('vehicle_id', $this->bike->id)->get()));
    }
}
