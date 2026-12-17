<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\SpendingLimitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One person's month, week and day limits for normal expenses. They warn and never block.
 */
class SpendingLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $food;

    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday: the week started on 14 Dec
        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = $this->newUser();
        $this->food = ExpenseCategory::create(['name' => 'Eating out', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    private function newUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    private function spend(string $date, float $amount, bool $isVoluntary = false): Expense
    {
        return Expense::create([
            'user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => $date, 'time' => '10:00',
            'description' => 'Dinner', 'payment_method' => 'Cash', 'is_voluntary' => $isVoluntary,
        ]);
    }

    /**
     * @param  array<string, mixed>  $limits
     */
    private function setLimits(array $limits): void
    {
        $this->post(route('settings.choices'), ['my_part' => 'ask', 'limits' => $limits])->assertSessionHasNoErrors();
    }

    public function test_each_limit_counts_its_own_days(): void
    {
        $this->setLimits(['month' => 5000, 'week' => 1000, 'day' => 300]);
        $this->spend('2026-11-30', 9000);
        $this->spend('2026-12-02', 2000);
        $this->spend('2026-12-14', 700);
        $today = $this->spend('2026-12-17', 250);
        $this->spend('2026-12-17', 9000, isVoluntary: true);

        $status = app(SpendingLimitService::class)->status($this->user->id)->keyBy('period');
        $this->assertSame([2950.0, 950.0, 250.0], $status->pluck('spent')->all());
        $this->assertSame([2050.0, 50.0, 50.0], $status->pluck('left')->all());

        // The expense being edited is left out
        $this->assertSame(0.0, app(SpendingLimitService::class)->status($this->user->id, [$today->id])->firstWhere('period', 'day')['spent']);
    }

    public function test_the_hub_warns_at_eighty_percent_and_over(): void
    {
        $this->get(route('finance.index'))->assertOk()->assertSee('No limits for normal expenses yet.');
        $this->setLimits(['month' => 1000, 'day' => '']);
        $this->spend('2026-12-10', 799);
        $this->get(route('finance.index'))->assertOk()->assertSee('₹201.00 left')->assertDontSee('left of your limit');

        $this->spend('2026-12-11', 1);
        $this->get(route('finance.index'))->assertSee('₹200.00 left of your limit this month');

        $this->spend('2026-12-12', 320);
        $this->get(route('finance.index'))->assertSee('₹120.00 over your limit this month');
        $this->get(route('finance.index', ['view' => 'personal']))->assertOk()->assertDontSee('over your limit')->assertDontSee('My limits');
    }

    public function test_saving_over_the_limit_works(): void
    {
        $this->setLimits(['day' => 100]);
        $this->get(route('expenses.create'))->assertOk()->assertSee('data-xf="limits"', false);
        $this->post(route('expenses.store'), [
            'amount' => 500, 'date' => '2026-12-17', 'time' => '20:00', 'description' => 'Dinner', 'category_id' => $this->food->id, 'payment_method' => 'Cash', 'paid_by' => 'Me',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_limits_belong_to_one_person_and_must_be_numbers(): void
    {
        $this->setLimits(['month' => 5000]);
        $this->post(route('settings.choices'), ['my_part' => 'ask', 'limits' => ['week' => -5]])->assertSessionHasErrors('limits.week');
        $this->assertSame(['month' => 5000.0], app(SpendingLimitService::class)->limits($this->user->id));
        $this->assertSame([], app(SpendingLimitService::class)->limits($this->newUser()->id));

        $this->setLimits(['month' => '', 'week' => '', 'day' => '']);
        $this->assertSame([], app(SpendingLimitService::class)->limits($this->user->id));
    }
}
