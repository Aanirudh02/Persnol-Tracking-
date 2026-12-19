<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\SpendingLimit;
use App\Models\User;
use App\Services\SpendingLimitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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
    private function setLimits(array $limits, string $book = 'normal'): void
    {
        foreach (array_filter($limits) as $period => $amount) {
            $this->postLimit(compact('book', 'period', 'amount'))->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, mixed>  $limit
     */
    private function postLimit(array $limit): TestResponse
    {
        $book = $limit['book'] ?? 'normal';
        unset($limit['book']);

        return $this->post(route('limits.store'), ['limits' => [$book => [['period' => 'month', 'repeats' => 'every', ...$limit]]]]);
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
        $this->get(route('finance.index'))->assertOk()->assertSee('No limits yet.');
        $this->setLimits(['month' => 1000, 'day' => '']);
        $this->spend('2026-12-10', 799);
        $this->get(route('finance.index'))->assertOk()->assertSee('₹201.00 left')->assertDontSee('left of your limit');

        $this->spend('2026-12-11', 1);
        $this->get(route('finance.index'))->assertSee('₹200.00 left of your limit this month');

        $this->spend('2026-12-12', 320);
        $this->get(route('finance.index'))->assertSee('₹120.00 over your limit this month');
        $this->get(route('finance.index', ['view' => 'personal']))->assertOk()->assertDontSee('over your limit')->assertSee('No limits yet.');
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
        $this->postLimit(['period' => 'week', 'amount' => -5])->assertSessionHasErrors('limits.normal.0.amount');
        $this->postLimit(['period' => 'year', 'amount' => 5])->assertSessionHasErrors('limits.normal.0.period');
        $this->postLimit(['period' => 'week', 'amount' => ''])->assertSessionHasErrors(['limits.normal.0.amount' => 'Enter the limit.']);
        $limits = app(SpendingLimitService::class);
        $this->assertSame(['month' => 5000.0], $limits->status($this->user->id)->pluck('limit', 'period')->all());
        $mine = SpendingLimit::query()->sole();

        $this->actingAs($this->newUser());
        $this->assertCount(0, $limits->status(auth()->id()));
        $this->post(route('limits.store'), ['known' => [$mine->id]])->assertSessionHasNoErrors();
        $this->assertModelExists($mine);
    }

    private function spendPersonal(PersonalExpenseCategory $category, string $date, float $amount, bool $isVoluntary = false): PersonalExpense
    {
        return PersonalExpense::create([
            'user_id' => $this->user->id, 'category_id' => $category->id, 'amount' => $amount, 'gst_amount' => 10, 'date' => $date, 'description' => 'Tablets',
            'payment_method' => 'Cash', 'done_by' => 'Me', 'is_voluntary' => $isVoluntary,
        ]);
    }

    public function test_a_category_limit_counts_its_month_and_subcategories_in_its_own_book(): void
    {
        $tea = ExpenseCategory::create(['name' => 'Tea', 'user_id' => $this->user->id, 'parent_id' => $this->food->id]);
        $family = PersonalExpenseCategory::create(['name' => 'Medicines', 'user_id' => $this->user->id]);
        $this->postLimit(['category_id' => $this->food->id, 'amount' => 1000])->assertSessionHasNoErrors();
        $this->postLimit(['category_id' => $tea->id, 'amount' => 100])->assertSessionHasNoErrors();
        $this->postLimit(['book' => 'personal', 'category_id' => $family->id, 'amount' => 500])->assertSessionHasNoErrors();

        $this->spend('2026-11-30', 900);
        $this->spend('2026-12-02', 300);
        $this->spend('2026-12-03', 9000, isVoluntary: true);
        $cup = $this->spend('2026-12-04', 120);
        $cup->update(['category_id' => $tea->id]);
        $tablets = $this->spendPersonal($family, '2026-12-05', 430);
        $this->spendPersonal($family, '2026-12-06', 9000, isVoluntary: true);

        $limits = app(SpendingLimitService::class);
        $this->assertSame(['Eating out → Tea' => 120.0, 'Eating out' => 420.0], $limits->categoryStatus($this->user->id, 'normal')->pluck('spent', 'label')->all());
        $this->assertSame(['Medicines' => 440.0], $limits->categoryStatus($this->user->id, 'personal')->pluck('spent', 'label')->all());
        $this->assertSame(0.0, $limits->categoryStatus($this->user->id, 'personal', [$tablets->id])->first()['spent']);

        $this->get(route('finance.index'))->assertOk()->assertSee('Eating out → Tea: ₹20.00 over the limit this month')->assertSee('Medicines: ₹60.00 left this month')->assertDontSee('Eating out: ');
        $this->get(route('finance.index', ['view' => 'personal']))->assertOk()->assertSee('Personal categories')->assertDontSee('Normal categories');
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertDontSee('My limits');
        $this->get(route('personal-expenses.create'))->assertOk()->assertSee('data-xf="limits"', false)->assertSee('in Medicines this month');
        $this->get(route('expenses.create'))->assertOk()->assertSee('in Eating out this month')->assertDontSee('in Medicines this month');
        $this->get(route('settings.index'))->assertOk()->assertSee('My limits');
    }

    public function test_category_limits_are_checked_and_can_be_removed(): void
    {
        $other = ExpenseCategory::create(['name' => 'Not mine', 'user_id' => $this->newUser()->id]);
        $this->postLimit(['category_id' => $other->id, 'amount' => 5])->assertSessionHasErrors(['limits.normal.0.category_id' => 'Pick a category from the list.']);
        $this->postLimit(['category_id' => $this->food->id, 'amount' => 900]);
        $this->postLimit(['category_id' => $this->food->id, 'amount' => 1000]);
        $this->postLimit(['category_id' => $this->food->id, 'period' => 'week', 'amount' => 300]);
        $this->spend('2026-12-02', 500);
        $this->spend('2026-12-15', 100);

        $limits = app(SpendingLimitService::class);
        $status = $limits->categoryStatus($this->user->id, 'normal');
        $this->assertSame(['month' => 400.0, 'week' => 200.0], $status->pluck('left', 'period')->all());

        // An archived category is not shown, and its limit is back with it
        $this->food->update(['is_archived' => true]);
        $this->assertCount(0, $limits->categoryStatus($this->user->id, 'normal'));
        $this->get(route('limits.index'))->assertOk();
        $this->food->update(['is_archived' => false]);

        $this->post(route('limits.store'), ['limits' => ['normal' => [['category_id' => $this->food->id, 'period' => 'month', 'repeats' => 'every', 'amount' => 1000]]], 'known' => $status->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertSame(['month'], $limits->categoryStatus($this->user->id, 'normal')->pluck('period')->all());
    }

    public function test_personal_expenses_have_limits_of_their_own(): void
    {
        $family = PersonalExpenseCategory::create(['name' => 'Medicines', 'user_id' => $this->user->id]);
        $this->setLimits(['month' => 1000, 'day' => 100], 'personal');
        $this->spend('2026-12-17', 5000);
        $this->spendPersonal($family, '2026-12-02', 790);
        $today = $this->spendPersonal($family, '2026-12-17', 140);
        $this->spendPersonal($family, '2026-11-30', 9000);

        $limits = app(SpendingLimitService::class);
        $this->assertCount(0, $limits->status($this->user->id));
        $this->assertSame([950.0, 150.0], $limits->status($this->user->id, [], 'personal')->pluck('spent')->all());
        $this->assertSame([800.0, 0.0], $limits->status($this->user->id, [$today->id], 'personal')->pluck('spent')->all());

        $this->get(route('finance.index'))->assertOk()->assertSee('₹50.00 over your personal limit today')->assertSee('₹50.00 left of your personal limit this month');
        $this->get(route('finance.index', ['view' => 'normal']))->assertOk()->assertDontSee('personal limit')->assertSee('No limits yet.');
        $this->get(route('personal-expenses.create'))->assertOk()->assertSee('"limit":1000', false);
        $this->get(route('expenses.create'))->assertOk()->assertDontSee('"limit":1000', false);
    }
}
