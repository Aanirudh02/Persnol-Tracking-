<?php

namespace Tests\Feature;

use App\Models\ScooterTrip;
use App\Models\User;
use App\Services\Maps\MapProviderInterface;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * "Log trip" is for trips already done: it takes a start and an end time.
 */
class TripLogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
        $this->mock(MapProviderInterface::class)->shouldReceive('routeDistanceKm')->andReturn(5.0);
    }

    public function test_the_page_and_the_menu_say_log_trip_and_ask_for_both_times(): void
    {
        $this->get(route('scooter.plan'))->assertOk()
            ->assertSee('Log trip')->assertDontSee('Trip Planner')->assertDontSee('Plan Trip')
            ->assertSee('name="start_time"', false)->assertSee('name="end_time"', false);
    }

    public function test_a_logged_trip_keeps_its_times_and_how_long_it_took(): void
    {
        $this->log(['start_time' => '08:10', 'end_time' => '08:50'])->assertRedirect(route('scooter.index'))->assertSessionHasNoErrors();
        // A second trip of the same day, and one that went past midnight
        $this->log(['start_time' => '09:00', 'end_time' => '09:05'])->assertRedirect(route('scooter.index'));
        $this->log(['date' => '2026-12-14', 'start_time' => '23:50', 'end_time' => '00:20'])->assertRedirect(route('scooter.index'));

        $this->assertSame(
            [['08:10', '08:50', 40], ['09:00', '09:05', 5], ['23:50', '00:20', 30]],
            ScooterTrip::query()->orderBy('id')->get()->map(fn (ScooterTrip $trip): array => $this->times($trip))->all()
        );
    }

    public function test_both_times_are_needed_and_a_trip_that_has_not_ended_is_refused(): void
    {
        $this->log([])->assertSessionHasErrors(['start_time', 'end_time']);
        $this->log(['start_time' => '09:30', 'end_time' => '11:00'])->assertSessionHasErrors('end_time');
        // Ends before it starts today, so it would end tomorrow
        $this->log(['start_time' => '09:00', 'end_time' => '08:00'])->assertSessionHasErrors('end_time');
        $this->log(['date' => '2026-12-16', 'start_time' => '08:00', 'end_time' => '08:30'])->assertSessionHasErrors('date');

        $this->assertSame(0, ScooterTrip::query()->count());
    }

    public function test_an_edit_changes_the_times_only_when_they_are_changed(): void
    {
        $trip = ScooterTrip::query()->create(['user_id' => $this->user->id, 'title' => 'Ride', 'date' => '2026-12-10', 'start_time' => '14:32:17', 'end_time' => '14:52:50', 'duration_minutes' => 20, 'status' => 'completed']);
        $this->get(route('scooter.edit', $trip))->assertOk()->assertSee('value="14:32"', false)->assertSee('value="14:52"', false);

        $this->change($trip, ['start_time' => '14:32', 'end_time' => '14:52'])->assertSessionHasNoErrors();
        $this->assertSame(['14:32:17', '14:52:50', 20], [$trip->refresh()->start_time, $trip->end_time, $trip->duration_minutes]);

        $this->change($trip, ['start_time' => '14:32', 'end_time' => '15:02'])->assertSessionHasNoErrors();
        $this->assertSame(['14:32', '15:02', 29], $this->times($trip->refresh()));
    }

    public function test_an_old_trip_without_times_can_still_be_edited(): void
    {
        $trip = ScooterTrip::query()->create(['user_id' => $this->user->id, 'title' => 'Ride', 'date' => '2026-12-10', 'status' => 'completed']);

        $this->change($trip, ['start_time' => '', 'end_time' => ''])->assertSessionHasNoErrors()->assertRedirect(route('scooter.index'));

        $this->assertSame([null, null], [$trip->refresh()->start_time, $trip->end_time]);
    }

    /**
     * @return array<string, mixed>
     */
    private function places(): array
    {
        return ['from_label' => 'Home', 'to_label' => 'Office', 'start_latitude' => 11.01, 'start_longitude' => 77.01, 'end_latitude' => 11.03, 'end_longitude' => 77.03];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function log(array $fields): TestResponse
    {
        return $this->post(route('scooter.plan.store'), [...$this->places(), 'date' => '2026-12-15', ...$fields]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function change(ScooterTrip $trip, array $fields): TestResponse
    {
        return $this->put(route('scooter.update', $trip), [...$this->places(), 'date' => $trip->date->toDateString(), ...$fields]);
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     */
    private function times(ScooterTrip $trip): array
    {
        return [substr($trip->start_time, 0, 5), substr($trip->end_time, 0, 5), $trip->duration_minutes];
    }
}
