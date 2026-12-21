<?php

namespace Tests\Feature;

use App\Models\ScooterTrip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The free map servers: their answers are kept for long, and silence is said, not shown as "nothing found".
 */
class MapServersTest extends TestCase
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

    public function test_a_search_says_when_no_server_answers(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->getJson(route('geo.search', ['q' => 'Central library']))
            ->assertStatus(503)->assertJsonPath('message', 'The map search is not answering. Try again in a moment.');
        $this->post(route('scooter.plan.store'), ['from_label' => 'Central library', 'to_label' => 'Town hall', 'start_time' => '08:00', 'end_time' => '08:30'])
            ->assertSessionHasErrors(['from_label' => 'The map search is not answering. Try again in a moment.']);
    }

    public function test_a_search_with_no_match_is_not_an_error(): void
    {
        Http::fake(['https://photon.komoot.io/*' => Http::response(['features' => []]), '*' => Http::response([])]);

        $this->getJson(route('geo.search', ['q' => 'Nowhere at all']))->assertOk()->assertExactJson([]);
    }

    public function test_the_same_words_are_not_asked_again_for_weeks_but_new_trips_still_show(): void
    {
        Http::fake([
            'https://photon.komoot.io/*' => Http::response(['features' => [['properties' => ['name' => 'Central library'], 'geometry' => ['coordinates' => [76.96, 11.01]]]]]),
            '*' => Http::response([]),
        ]);
        $this->getJson(route('geo.search', ['q' => 'Central library']))->assertOk()->assertJsonCount(1);

        $this->travel(20)->days();
        ScooterTrip::query()->create(['user_id' => $this->user->id, 'title' => 'Ride', 'date' => '2026-12-20', 'status' => 'completed', 'from_label' => 'Central library gate', 'start_latitude' => 11.05, 'start_longitude' => 77.05]);

        $this->getJson(route('geo.search', ['q' => 'Central library']))->assertOk()->assertJsonCount(2);
        Http::assertSentCount(2);
    }

    public function test_a_route_is_kept_for_months(): void
    {
        Http::fake(['https://router.project-osrm.org/*' => Http::response(['routes' => [['distance' => 4200]]])]);
        $address = route('geo.route', ['waypoints' => json_encode([['lat' => 11.01, 'lng' => 77.01], ['lat' => 11.03, 'lng' => 77.03]])]);

        $this->getJson($address)->assertJsonPath('distance_km', 4.2);
        $this->travel(60)->days();
        $this->getJson($address)->assertJsonPath('distance_km', 4.2);

        Http::assertSentCount(1);
    }

    public function test_a_trip_saved_without_the_route_server_says_its_distance_is_an_estimate(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->post(route('scooter.plan.store'), [
            'from_label' => 'Home', 'to_label' => 'Office', 'start_latitude' => 11.01, 'start_longitude' => 77.01, 'end_latitude' => 11.03, 'end_longitude' => 77.03,
            'date' => '2026-12-14', 'start_time' => '08:00', 'end_time' => '08:30',
        ])->assertRedirect(route('scooter.index'));

        $this->assertStringContainsString('straight-line estimate', session('success'));
    }
}
