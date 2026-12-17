<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Saving;
use App\Models\SavingsGoal;
use App\Models\User;
use App\Services\SavingsGoalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsGoalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
    }

    private function saving(string $goal, float $amount, float $withdrawn = 0): Saving
    {
        return Saving::create([
            'user_id' => $this->user->id, 'amount' => $amount, 'withdrawn_amount' => $withdrawn, 'source' => 'Salary', 'goal_or_category' => $goal,
            'saved_date' => '2026-12-01', 'status' => 'active',
        ]);
    }

    public function test_a_goal_shows_what_is_left_and_how_much_a_month(): void
    {
        $this->saving('laptop', 12000, withdrawn: 2000);
        $this->saving('Laptop', 5000);
        $this->post(route('savings-goals.store'), ['name' => 'Laptop', 'target_amount' => 55000, 'target_date' => '2027-03-31'])->assertSessionHasNoErrors();

        $row = app(SavingsGoalService::class)->progress($this->user->id)->sole();
        $this->assertSame([15000.0, 40000.0, 27, 4, 10000.0], [$row['saved'], $row['left'], $row['percent'], $row['months'], $row['monthly']]);
        $this->get(route('savings.index'))->assertOk()->assertSee('₹40,000 left. Save ₹10,000 a month to make it by 31 Mar 2027.');
    }

    public function test_reached_late_and_names_without_a_target(): void
    {
        $this->saving('Phone', 20000);
        $this->saving('Trip', 500);
        $this->saving('Emergency', 700);
        SavingsGoal::factory()->create(['user_id' => $this->user->id, 'name' => 'Phone', 'target_amount' => 20000]);
        SavingsGoal::factory()->create(['user_id' => $this->user->id, 'name' => 'Trip', 'target_amount' => 900, 'target_date' => '2026-12-01']);

        $this->get(route('savings.index'))->assertOk()->assertSee('Reached')->assertSee('The date, 01 Dec 2026, has passed.')->assertSee('No target yet.')->assertSee('Set target: Emergency');
    }

    public function test_a_new_name_takes_the_savings_along_and_deleting_keeps_them(): void
    {
        $saving = $this->saving('bike', 3000);
        $goal = SavingsGoal::factory()->create(['user_id' => $this->user->id, 'name' => 'Bike', 'target_amount' => 80000]);

        $this->post(route('savings-goals.update', $goal), ['name' => 'New bike', 'target_amount' => 90000])->assertSessionHasNoErrors();
        $this->assertSame('New bike', $saving->fresh()->goal_or_category);
        $this->delete(route('savings-goals.destroy', $goal));
        $this->assertDatabaseCount('savings_goals', 0);
        $this->assertNotNull($saving->fresh());
    }

    public function test_wrong_values_and_other_people(): void
    {
        $goal = SavingsGoal::factory()->create(['user_id' => $this->user->id, 'name' => 'Laptop']);
        $this->post(route('savings-goals.store'), ['name' => 'laptop', 'target_amount' => 0])->assertSessionHasErrors(['name', 'target_amount']);

        $theirs = SavingsGoal::factory()->create();
        $this->post(route('savings-goals.update', $theirs), ['name' => 'Mine', 'target_amount' => 5])->assertForbidden();
        $this->delete(route('savings-goals.destroy', $theirs))->assertForbidden();
        $this->post(route('savings-goals.update', $goal), ['name' => 'Laptop', 'target_amount' => 70])->assertSessionHasNoErrors();
    }
}
