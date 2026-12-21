<?php

namespace Tests\Feature;

use App\Models\SavedPlace;
use App\Models\ScooterTrip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The person's own places: the search of a trip offers them first.
 */
class SavedPlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
        Http::fake(['https://photon.komoot.io/*' => Http::response(['features' => []]), 'https://router.project-osrm.org/*' => Http::response(['routes' => [['distance' => 3000]]]), '*' => Http::response([])]);
    }

    public function test_the_migration_gives_everybody_the_places_that_were_in_the_code(): void
    {
        $other = User::factory()->create();
        $migration = require glob(database_path('migrations/*_create_saved_places_table.php'))[0];
        Schema::drop('saved_places');

        $migration->up();

        $this->assertSame([21, 21], [SavedPlace::query()->where('user_id', $this->user->id)->count(), SavedPlace::query()->where('user_id', $other->id)->count()]);
        foreach (['ngp college' => 'N.G.P.', 'kalapati' => 'Kalapatti', 'mahil pharmacy' => 'Mahil', 'nehru nagar' => 'Nehru Nagar', 'd mart' => 'DMart'] as $words => $found) {
            $this->assertStringContainsString($found, $this->search($words)[0]['label'], $words);
        }
        // The two places on one spot are both offered
        $this->assertContains('IMIK Technologies, Nehru Nagar, Coimbatore, Tamil Nadu 641014', array_column($this->search('nehru nagar'), 'label'));
        $this->assertContains('414-A Tex Park Road, Nehru Nagar West, Coimbatore, Tamil Nadu 641014', array_column($this->search('nehru nagar'), 'label'));
    }

    public function test_a_place_can_be_added_changed_and_deleted(): void
    {
        $this->get(route('scooter.places.index'))->assertOk()->assertSee('No saved places yet');

        $this->post(route('scooter.places.store'), ['name' => "Amma's house", 'latitude' => 11.01, 'longitude' => 77.02, 'keywords' => 'amma'])->assertRedirect(route('scooter.places.index'));
        $place = SavedPlace::query()->sole();
        $this->assertSame([$this->user->id, "Amma's house", 11.01, 77.02, 'amma'], [$place->user_id, $place->name, $place->latitude, $place->longitude, $place->keywords]);
        $this->get(route('scooter.places.index'))->assertSee('Also: amma');

        $this->put(route('scooter.places.update', $place), ['name' => 'Home', 'latitude' => 11.5, 'longitude' => 77.5])->assertSessionHasNoErrors();
        $this->assertSame(['Home', 11.5], [$place->refresh()->name, $place->latitude]);

        $this->delete(route('scooter.places.destroy', $place))->assertRedirect(route('scooter.places.index'));
        $this->assertSame(0, SavedPlace::query()->count());
    }

    public function test_a_wrong_spot_is_refused(): void
    {
        $this->post(route('scooter.places.store'), ['name' => '', 'latitude' => 95, 'longitude' => 'x'])
            ->assertSessionHasErrors(['name', 'latitude', 'longitude']);
    }

    public function test_another_persons_place_is_never_shown_or_changed(): void
    {
        $theirs = SavedPlace::factory()->create(['name' => 'Secret office']);

        $this->get(route('scooter.places.index'))->assertDontSee('Secret office');
        $this->assertSame([], $this->search('secret office'));
        $this->put(route('scooter.places.update', $theirs), ['name' => 'Mine', 'latitude' => 1, 'longitude' => 1])->assertForbidden();
        $this->delete(route('scooter.places.destroy', $theirs))->assertForbidden();
        $this->assertSame('Secret office', $theirs->refresh()->name);
    }

    public function test_a_trip_can_be_logged_between_saved_places_by_typing_their_names(): void
    {
        SavedPlace::factory()->create(['user_id' => $this->user->id, 'name' => 'Home', 'latitude' => 11.01, 'longitude' => 77.01]);
        SavedPlace::factory()->create(['user_id' => $this->user->id, 'name' => 'Home road shop', 'latitude' => 11.09, 'longitude' => 77.09]);
        SavedPlace::factory()->create(['user_id' => $this->user->id, 'name' => 'My work', 'keywords' => 'office, ', 'latitude' => 11.03, 'longitude' => 77.03]);

        $this->post(route('scooter.plan.store'), ['from_label' => 'home', 'to_label' => 'office', 'date' => '2026-12-14', 'start_time' => '08:00', 'end_time' => '08:20'])
            ->assertSessionHasNoErrors();

        $trip = ScooterTrip::query()->sole();
        $this->assertEquals([11.01, 11.03, 3.0], [$trip->start_latitude, $trip->end_latitude, $trip->one_way_km]);
        // An empty word between commas matches nothing
        $this->assertSame([], $this->search('somewhere else'));
    }

    /**
     * @return array<int, array{label: string, lat: float, lng: float}>
     */
    private function search(string $words): array
    {
        return $this->getJson(route('geo.search', ['q' => $words]))->assertOk()->json();
    }
}
