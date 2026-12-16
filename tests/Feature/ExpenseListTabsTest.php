<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Category tabs, description search and the Actions menu on the normal and personal expense lists.
 */
class ExpenseListTabsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function expense(string $description, float $amount, ?int $categoryId, array $extra = []): Expense
    {
        return Expense::create([
            'user_id' => $this->user->id, 'description' => $description, 'amount' => $amount, 'gst_amount' => 0, 'category_id' => $categoryId,
            'date' => '2026-12-10', 'time' => '09:00', 'payment_method' => 'UPI', 'paid_by' => 'Me', 'paid_by_type' => 'me', ...$extra,
        ]);
    }

    /**
     * @return array<string, array{0: int, 1: float}>
     */
    private function tabsOf(TestResponse $response, string $level = 'mains'): array
    {
        return $response->viewData('tabs')[$level]->mapWithKeys(fn (array $tab): array => [$tab['name'] => [$tab['count'], $tab['amount']]])->all();
    }

    public function test_tabs_count_all_pages_and_follow_the_filters(): void
    {
        $food = ExpenseCategory::create(['name' => 'Food A', 'user_id' => $this->user->id]);
        $tea = ExpenseCategory::create(['name' => 'Tea A', 'user_id' => $this->user->id, 'parent_id' => $food->id]);
        $bills = ExpenseCategory::create(['name' => 'Bills A', 'user_id' => $this->user->id]);
        foreach (range(1, 20) as $number) {
            $this->expense('Tea '.$number, 10, $tea->id);
        }
        $this->expense('Lunch', 50, $food->id);
        $this->expense('Broadband', 700, $bills->id);
        $this->expense('Old one', 5, null);
        $this->expense('Settled bill', 300, $bills->id, ['is_closed' => true]);

        $all = $this->get(route('expenses.index'))->assertOk();
        $this->assertSame(['Bills A' => [2, 700.0], 'Food A' => [21, 250.0], 'No category' => [1, 5.0]], $this->tabsOf($all));
        $this->assertSame(['count' => 24, 'amount' => 955.0], $all->viewData('tabs')['all']);
        $this->assertSame(955.0, $all->viewData('ownedTotalAmount'));

        $inFood = $this->get(route('expenses.index', ['category_id' => $food->id]))->assertOk();
        $this->assertSame(250.0, $inFood->viewData('ownedTotalAmount'));
        $this->assertSame(21, $inFood->viewData('expenses')->total());
        $this->assertSame(['Tea A' => [20, 200.0]], $this->tabsOf($inFood, 'subs'));
        $this->assertCount(3, $inFood->viewData('tabs')['mains']);

        $this->assertSame(20, $this->get(route('expenses.index', ['category_id' => $tea->id]))->viewData('expenses')->total());
        $this->assertSame(['Old one'], $this->get(route('expenses.index', ['category_id' => 'none']))->viewData('expenses')->pluck('description')->all());

        $withSettled = $this->get(route('expenses.index', ['include_closed' => 1]));
        $this->assertSame([2, 1000.0], $this->tabsOf($withSettled)['Bills A']);
        $this->assertSame(['Food A' => [20, 200.0]], $this->tabsOf($this->get(route('expenses.index', ['search' => 'TEA']))));
    }

    public function test_a_new_category_gets_its_tab_from_the_first_entry(): void
    {
        $travel = ExpenseCategory::create(['name' => 'Travel A', 'user_id' => $this->user->id]);
        $this->assertArrayNotHasKey('Travel A', $this->tabsOf($this->get(route('expenses.index'))));

        $this->expense('Train', 90, $travel->id);
        $this->assertSame([1, 90.0], $this->tabsOf($this->get(route('expenses.index')))['Travel A']);
    }

    public function test_search_ignores_letter_case_and_changes_the_total(): void
    {
        $this->expense('Airtel Recharge 349', 349, null);
        $this->expense('Lunch', 60, null);

        $response = $this->get(route('expenses.index', ['search' => ' airtel RE ']))->assertOk();
        $this->assertSame(['Airtel Recharge 349'], $response->viewData('expenses')->pluck('description')->all());
        $this->assertSame(349.0, $response->viewData('ownedTotalAmount'));
    }

    public function test_search_shows_the_balance_of_each_friend_in_the_results(): void
    {
        $friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi', 'role' => 'Friend']);
        $expense = $this->expense('Dinner', 300, null);
        $expense->friendSplits()->create([
            'user_id' => $this->user->id, 'friend_id' => $friend->id, 'description' => 'Dinner', 'date' => '2026-12-10',
            'total_amount' => 300, 'my_share' => 200, 'friend_share' => 100, 'paid_by_me_amount' => 300, 'paid_by_friend_amount' => 0,
        ]);

        $this->get(route('expenses.index', ['search' => 'dinner']))->assertOk()->assertSee('Balance now:')->assertSee('owes me ₹100.00');
        $this->get(route('expenses.index'))->assertOk()->assertDontSee('Balance now:');
    }

    public function test_personal_list_has_the_same_tabs_search_and_net_amounts(): void
    {
        $home = PersonalExpenseCategory::create(['name' => 'Home A', 'user_id' => $this->user->id]);
        $milk = PersonalExpenseCategory::create(['name' => 'Milk A', 'user_id' => $this->user->id, 'parent_id' => $home->id]);
        $make = fn (string $description, float $amount, int $categoryId, array $extra = []) => PersonalExpense::create([
            'user_id' => $this->user->id, 'description' => $description, 'amount' => $amount, 'gst_amount' => 0, 'category_id' => $categoryId,
            'date' => '2026-12-10', 'payment_method' => 'Cash', 'done_by' => 'Me', 'classification' => 'necessary', ...$extra,
        ]);
        $make('Milk', 30, $milk->id);
        $repair = $make('Sink repair', 500, $home->id);
        $repair->moneyBacks()->create(['user_id' => $this->user->id, 'kind' => 'refund', 'amount' => 100, 'date' => '2026-12-11', 'payment_method' => 'Cash']);

        $all = $this->get(route('personal-expenses.index'))->assertOk();
        $this->assertSame(['Home A' => [2, 430.0]], $this->tabsOf($all));
        $this->assertEqualsWithDelta($all->viewData('totalAmount'), $all->viewData('tabs')['all']['amount'], 0.001);

        $one = $this->get(route('personal-expenses.index', ['search' => 'MILK', 'category_id' => $home->id]))->assertOk();
        $this->assertSame(['Milk'], $one->viewData('expenses')->pluck('description')->all());
        $this->assertSame(30.0, $one->viewData('totalAmount'));
    }

    public function test_every_row_action_is_in_the_menu(): void
    {
        $this->expense('Lunch', 60, null);
        $this->get(route('expenses.index'))->assertOk()
            ->assertSeeInOrder(['aria-label="Actions: Lunch"', 'Settle', 'Edit', 'Money back', 'Archive', 'Delete'], false);

        PersonalExpense::create(['user_id' => $this->user->id, 'description' => 'Milk', 'amount' => 30, 'gst_amount' => 0, 'date' => '2026-12-10', 'payment_method' => 'Cash', 'classification' => 'necessary']);
        $this->get(route('personal-expenses.index'))->assertOk()
            ->assertSeeInOrder(['aria-label="Actions: Milk"', 'Settle', 'Edit', 'Money back', 'Also record as normal expense', 'Archive', 'Delete'], false);
    }
}
