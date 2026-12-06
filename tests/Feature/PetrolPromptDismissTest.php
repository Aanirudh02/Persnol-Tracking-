<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PetrolPromptDismissTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_petrol_reminder_can_be_closed_for_the_rest_of_the_week(): void
    {
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00', 'Asia/Kolkata')); // a Sunday, the default reminder day

        $this->actingAs($user)->get(route('notes.index'))
            ->assertOk()
            ->assertSee('Weekly Petrol Check')
            ->assertSee('Hide petrol reminder for this week');

        $this->actingAs($user)->post(route('daily.dismiss', ['type' => 'petrol']))->assertRedirect();

        $this->actingAs($user)->get(route('notes.index'))->assertOk()->assertDontSee('Weekly Petrol Check');

        Carbon::setTestNow(Carbon::parse('2026-12-13 12:00', 'Asia/Kolkata')); // next Sunday
        $this->actingAs($user)->get(route('notes.index'))->assertOk()->assertSee('Weekly Petrol Check');
    }
}
