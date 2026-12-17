<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\Income;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PlannedEntry;
use App\Models\RecurringMark;
use App\Models\Role;
use App\Models\User;
use App\Services\ComingUpService;
use App\Services\RecurringTracker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finance Hub (All / Personal / Normal), predictions on Coming up, and Pause and Skip.
 */
class FinanceHubTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $bills;

    private PersonalExpenseCategory $family;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = $this->newUser();
        $this->bills = ExpenseCategory::create(['name' => 'Bills', 'user_id' => $this->user->id]);
        $this->family = PersonalExpenseCategory::create(['name' => 'Family', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    private function newUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    private function expense(string $date, float $amount, string $description = 'Broadband bill'): Expense
    {
        return Expense::create([
            'user_id' => $this->user->id, 'category_id' => $this->bills->id, 'amount' => $amount, 'gst_amount' => 0,
            'date' => $date, 'time' => '10:00', 'description' => $description, 'payment_method' => 'UPI',
        ]);
    }

    private function personal(string $date, float $amount, string $description = 'Medicines', string $by = 'Me'): PersonalExpense
    {
        return PersonalExpense::create([
            'user_id' => $this->user->id, 'category_id' => $this->family->id, 'amount' => $amount, 'date' => $date, 'time' => '10:00',
            'description' => $description, 'payment_method' => 'Cash', 'done_by' => $by, 'classification' => 'necessary', 'is_voluntary' => false, 'gst_amount' => 0,
        ]);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function spent(array $query = []): array
    {
        return $this->get(route('finance.index', $query))->assertOk()->viewData('spent');
    }

    private function broadband(): RecurringMark
    {
        foreach (['2026-10-05', '2026-11-05', '2026-12-05'] as $date) {
            $this->expense($date, 500);
        }

        return app(RecurringTracker::class)->save(new RecurringMark(['user_id' => $this->user->id, 'book' => 'normal']), ['name' => 'Broadband bill', 'match' => RecurringMark::ITEM, 'timing' => '1 month']);
    }

    private function nextDate(RecurringMark $mark): ?string
    {
        return app(ComingUpService::class)->nextDate($mark->fresh(), app(RecurringTracker::class)->entriesOf($mark->fresh()))?->toDateString();
    }

    public function test_all_is_the_default_and_counts_an_expense_in_both_lists_once(): void
    {
        $this->expense('2026-12-02', 1000);
        $this->personal('2026-12-03', 300);
        $this->personal('2026-12-04', 200, 'Doctor')->syncLinkedNormalExpense();

        $this->get(route('finance.index'))->assertOk()->assertViewHas('view', 'all');
        $all = $this->spent();
        $this->assertSame(1500.0, $all['total']);
        $this->assertSame(['normal' => 1000.0, 'personal' => 500.0], $all['byBook']->sortKeys()->all());
        $this->assertSame(200.0, $all['copied']);
        $this->assertSame(500.0, $this->spent(['view' => 'personal'])['total']);

        // The same total as the Expenses page, which lists the copy
        $this->assertSame(1200.0, $this->spent(['view' => 'normal'])['total']);
        $this->assertSame(1500.0, $this->spent(['view' => 'nonsense'])['total']);
    }

    public function test_a_running_month_is_compared_with_the_same_days(): void
    {
        $this->expense('2026-11-10', 400);
        $this->expense('2026-11-28', 900);
        $this->expense('2026-12-10', 600);

        $now = $this->spent();
        $this->assertSame([600.0, 400.0], [$now['soFar'], $now['before']]);
        $this->assertSame(['name' => 'Bills', 'total' => 600.0, 'before' => 400.0], $now['categories']->first());

        $november = $this->spent(['month' => '2026-11']);
        $this->assertSame([1300.0, 0.0], [$november['total'], $november['before']]);
        $this->assertNull($november['week']);

        // A month to come and a wrong one give this month
        $this->assertSame(600.0, $this->spent(['month' => '2027-03'])['total']);
        $this->assertSame(600.0, $this->spent(['month' => 'x'])['total']);
    }

    public function test_the_personal_tab_shows_who_paid_and_no_balances(): void
    {
        $this->personal('2026-12-03', 300, 'Medicines', 'Father');
        $this->personal('2026-12-04', 100);

        $page = $this->get(route('finance.index', ['view' => 'personal']))->assertOk()->assertSee('Who Paid')->assertDontSee('Current Balance');
        $this->assertSame(['Father', 'Me'], $page->viewData('spent')['people']->pluck('name')->all());
        $this->get(route('finance.index'))->assertSee('Current Balance')->assertDontSee('Who Paid');
    }

    public function test_archived_and_voluntary_personal_expenses_are_left_out(): void
    {
        $this->personal('2026-12-03', 300)->update(['is_archived' => true]);
        $this->personal('2026-12-03', 300)->update(['is_voluntary' => true]);
        $this->personal('2026-12-03', 50);

        $this->assertSame(50.0, $this->spent(['view' => 'personal'])['total']);
    }

    public function test_recent_expenses_are_there_on_the_first_day_of_a_month(): void
    {
        $this->expense('2026-11-28', 900, 'Shoes');
        Carbon::setTestNow('2026-12-01 08:00:00');

        $this->assertSame(['Shoes'], $this->spent()['recent']->pluck('name')->all());
        $this->assertCount(0, $this->spent()['biggest']);
    }

    public function test_coming_up_the_balance_after_it_and_what_needs_attention(): void
    {
        PaymentWallet::create(['user_id' => $this->user->id, 'payment_method' => 'Cash', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-16']);
        $base = ['user_id' => $this->user->id];
        PlannedEntry::factory()->create([...$base, 'name' => 'Bike service', 'amount' => 400, 'due_on' => '2026-12-20']);
        PlannedEntry::factory()->create([...$base, 'name' => 'Old plan', 'amount' => 100, 'due_on' => '2026-12-10']);
        PlannedEntry::factory()->create([...$base, 'name' => 'Pocket money', 'amount' => 250, 'due_on' => '2026-12-22', 'book' => 'income']);
        PlannedEntry::factory()->create([...$base, 'name' => 'Gift for Mother', 'amount' => 70, 'due_on' => '2026-12-23', 'book' => 'personal']);
        $friend = Friend::create([...$base, 'name' => 'Ravi', 'role' => 'Friend']);
        CreditDebt::create([...$base, 'friend_id' => $friend->id, 'type' => 'credit', 'amount' => 90, 'amount_paid' => 0, 'date' => '2026-12-01', 'description' => 'Lunch', 'status' => 'yet_to_pay', 'source' => 'manual', 'payment_method' => 'Cash']);

        $page = $this->get(route('finance.index'))->assertOk();
        $this->assertSame(['Old plan', 'Bike service', 'Pocket money', 'Gift for Mother'], $page->viewData('next')['rows']->pluck('name')->all());
        // 1000 - 400 - 100 + 250; the family item is not taken from it
        $this->assertSame(750.0, $page->viewData('next')['after']);
        $texts = array_column($page->viewData('attention'), 'text');
        $this->assertContains('1 late in Coming up', $texts);
        $this->assertContains('₹90.00 in unpaid credits', $texts);

        $personal = $this->get(route('finance.index', ['view' => 'personal']))->assertOk();
        $this->assertSame(['Gift for Mother'], $personal->viewData('next')['rows']->pluck('name')->all());
        $this->assertSame([], $personal->viewData('attention'));
    }

    public function test_the_hub_names_what_the_app_found(): void
    {
        foreach (['2026-10-05', '2026-11-05', '2026-12-05'] as $date) {
            $this->expense($date, 500);
        }

        $this->get(route('finance.index'))->assertSee('1 repeating normal item found')->assertSee('Broadband bill');
        $this->get(route('finance.index', ['view' => 'personal']))->assertDontSee('repeating normal item');
    }

    public function test_a_prediction_is_made_real_with_changes(): void
    {
        $this->post(route('planned.store'), ['book' => 'normal', 'name' => 'Bike service', 'amount' => 400, 'due_on' => '2026-12-20', 'category_id' => $this->bills->id, 'note' => 'Oil too'])
            ->assertSessionHasNoErrors()->assertRedirect(route('coming-up.index'));
        $planned = PlannedEntry::query()->sole();
        $this->assertSame(0, Expense::query()->count());
        $this->get(route('coming-up.index'))->assertSee('Bike service')->assertViewHas('to_pay', 400.0);

        $url = route('expenses.create', ['planned' => $planned->id]);
        $page = $this->get($url)->assertOk()->assertSee('name="planned_id" value="'.$planned->id.'"', false);
        $this->assertSame(['400.00', 'Bike service', $this->bills->id, '2026-12-16'], array_values(array_intersect_key($page->viewData('copiedValues'), array_flip(['amount', 'description', 'category_id', 'date']))));

        $data = ['amount' => 450, 'date' => '2026-12-16', 'description' => 'Bike service', 'payment_method' => 'UPI', 'planned_id' => $planned->id];
        $this->post(route('expenses.store'), $data)->assertSessionHasErrors('category_id');
        $this->assertNull($planned->fresh()->done_on);

        $this->post(route('expenses.store'), [...$data, 'category_id' => $this->bills->id])->assertSessionHasNoErrors();
        $this->assertSame(450.0, (float) Expense::query()->sole()->amount);
        $this->assertSame('2026-12-16', $planned->fresh()->done_on->toDateString());
        $this->assertCount(0, $this->get(route('coming-up.index'))->viewData('rows'));
        $this->get($url)->assertNotFound();
    }

    public function test_family_and_income_predictions_are_made_real_too(): void
    {
        $gift = PlannedEntry::factory()->create(['user_id' => $this->user->id, 'book' => 'personal', 'name' => 'Gift', 'personal_category_id' => $this->family->id, 'due_on' => '2026-12-10']);
        $salary = PlannedEntry::factory()->create(['user_id' => $this->user->id, 'book' => 'income', 'name' => 'Salary', 'amount' => 900]);

        $this->assertSame('2026-12-10', $this->get(route('personal-expenses.create', ['planned' => $gift->id]))->assertOk()->viewData('copiedValues')['date']);
        $this->post(route('personal-expenses.store'), ['amount' => 70, 'date' => '2026-12-10', 'description' => 'Gift', 'payment_method' => 'Cash', 'category_id' => $this->family->id, 'done_by' => 'Me', 'planned_id' => $gift->id])->assertSessionHasNoErrors();
        $this->get(route('income.create', ['planned' => $salary->id]))->assertOk()->assertSee('value="Salary"', false);
        $this->post(route('income.store'), ['amount' => 900, 'source' => 'Job', 'date' => '2026-12-16', 'description' => 'Salary', 'payment_method' => 'UPI', 'planned_id' => $salary->id])->assertSessionHasNoErrors();

        $this->assertSame([1, 1], [PersonalExpense::query()->count(), Income::query()->count()]);
        $this->assertSame(0, PlannedEntry::query()->whereNull('done_on')->count());
    }

    public function test_predictions_are_checked_changed_and_deleted(): void
    {
        $this->post(route('planned.store'), ['book' => 'other', 'amount' => -1])->assertSessionHasErrors(['book', 'name', 'amount', 'due_on']);
        $planned = PlannedEntry::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->bills->id]);

        // A date after the next month is under Later, not in the totals. The category of another type is dropped.
        $this->post(route('planned.update', $planned), ['book' => 'personal', 'name' => 'Trip', 'amount' => '', 'due_on' => '2027-03-01', 'category_id' => $this->bills->id, 'personal_category_id' => $this->family->id])->assertSessionHasNoErrors();
        $this->assertSame([null, $this->family->id, null], [$planned->fresh()->category_id, $planned->fresh()->personal_category_id, $planned->fresh()->amount]);
        $page = $this->get(route('coming-up.index'))->assertSee('Later')->assertSee('Trip');
        $this->assertCount(0, $page->viewData('rows'));

        $this->delete(route('planned.destroy', $planned));
        $this->assertSame(0, PlannedEntry::query()->count());
    }

    public function test_pause_resume_and_the_day_it_runs_again(): void
    {
        $mark = $this->broadband();
        $this->assertSame('2027-01-05', $this->nextDate($mark));

        $this->post(route('recurring.pause', $mark), ['paused_until' => '2026-12-16'])->assertSessionHasErrors('paused_until');
        $this->post(route('recurring.pause', $mark))->assertSessionHasNoErrors();
        $this->assertNull($this->nextDate($mark));
        $page = $this->get(route('recurring.index'))->assertSee('Paused')->assertSee('When you resume it');
        $this->assertCount(0, $page->viewData('groups'));
        $this->assertCount(0, $this->get(route('coming-up.index'))->viewData('rows'));
        $this->get(route('recurring.show', $mark))->assertOk()->assertSee('paused')->assertSee('Resume');

        // Missed turns are not asked for, and no "Still running?" comes after the pause
        Carbon::setTestNow('2027-04-10 10:00:00');
        $this->assertCount(0, $this->get(route('recurring.index'))->viewData('quiet'));
        $this->post(route('recurring.resume', $mark));
        $this->assertSame('2027-05-05', $this->nextDate($mark));
        $this->assertCount(0, $this->get(route('recurring.index'))->viewData('quiet'));

        $this->post(route('recurring.pause', $mark), ['paused_until' => '2027-06-01']);
        $this->assertTrue($mark->fresh()->isPaused());
        $this->assertSame('2027-06-05', $this->nextDate($mark));
        Carbon::setTestNow('2027-06-01 08:00:00');
        $this->assertFalse($mark->fresh()->isPaused());
        $this->assertCount(1, $this->get(route('recurring.index'))->viewData('groups'));
    }

    public function test_a_paused_item_without_entries_is_not_listed_as_unknown(): void
    {
        $mark = app(RecurringTracker::class)->save(new RecurringMark(['user_id' => $this->user->id, 'book' => 'normal']), ['name' => 'Newspaper', 'match' => RecurringMark::ITEM, 'timing' => '1 month']);
        $this->assertCount(1, $this->get(route('coming-up.index'))->viewData('unknown'));

        $this->post(route('recurring.pause', $mark), ['paused_until' => '2027-02-01']);
        $this->assertCount(0, $this->get(route('coming-up.index'))->viewData('unknown'));
    }

    public function test_skip_leaves_out_one_turn_and_can_be_undone(): void
    {
        $mark = $this->broadband();
        $this->post(route('recurring.skip', $mark))->assertSessionHas('success', 'Broadband bill is skipped on 05 Jan 2027.');
        $this->assertSame('2027-02-05', $this->nextDate($mark));
        $this->get(route('recurring.index'))->assertSee('Undo skip');

        $this->delete(route('recurring.undo-skip', $mark));
        $this->assertSame('2027-01-05', $this->nextDate($mark));

        // Daily items have no single date to skip
        $mark->update(['every_unit' => 'day']);
        $this->post(route('recurring.skip', $mark))->assertSessionHas('error');
    }

    public function test_other_people_s_predictions_and_items_are_safe(): void
    {
        $mark = $this->broadband();
        $planned = PlannedEntry::factory()->create(['user_id' => $this->user->id, 'name' => 'Secret plan']);
        $this->actingAs($this->newUser());

        foreach (['pause', 'resume', 'skip'] as $action) {
            $this->post(route('recurring.'.$action, $mark))->assertForbidden();
        }
        $this->delete(route('recurring.undo-skip', $mark))->assertForbidden();
        $this->post(route('planned.update', $planned), ['book' => 'normal', 'name' => 'x', 'due_on' => '2026-12-20'])->assertForbidden();
        $this->delete(route('planned.destroy', $planned))->assertForbidden();
        $this->get(route('expenses.create', ['planned' => $planned->id]))->assertNotFound();
        $this->get(route('coming-up.index'))->assertDontSee('Secret plan');
        $this->assertSame(0.0, $this->spent()['total']);

        PlannedEntry::markReal(auth()->id(), 'normal', $planned->id);
        $this->assertNull($planned->fresh()->done_on);
    }
}
