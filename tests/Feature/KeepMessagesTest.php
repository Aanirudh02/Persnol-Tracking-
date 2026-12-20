<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The messages of a form reach the next page, also when a lookup in the background comes in between.
 */
class KeepMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_background_lookup_does_not_use_up_the_messages(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($user);

        $this->from(route('expenses.create'))->post(route('expenses.store'), [])->assertRedirect(route('expenses.create'));
        $this->getJson(route('recurring.hint', ['book' => 'normal', 'description' => 'Tea']))->assertOk();
        $this->get(route('search', ['q' => 'a']), ['Sec-Fetch-Mode' => 'cors']);
        $this->get(route('expenses.create'), ['Sec-Fetch-Mode' => 'navigate'])->assertOk()->assertSee('id="fe-server"', false);

        // The page showed them, so the next one does not
        $this->get(route('expenses.create'), ['Sec-Fetch-Mode' => 'navigate'])->assertOk()->assertDontSee('id="fe-server"', false);
    }
}
