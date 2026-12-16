<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A payer added for one expense only: balance tracked, not in the friends list, saved as a friend in one click.
 */
class OneTimePersonTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->category = ExpenseCategory::create(['name' => 'Food', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $payer
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function expenseWith(array $payer, array $extra = []): array
    {
        return [
            'amount' => 300, 'date' => '2026-12-16', 'description' => 'Lunch', 'payment_method' => 'UPI',
            'category_id' => $this->category->id, 'has_payers' => 1, 'record_as_combination' => 1,
            'split_my_share' => 200, 'split_paid_by_me_amount' => 300,
            'splits' => [['friend_share' => 100, 'paid_by_friend_amount' => 0, 'payment_method' => 'Cash', ...$payer]],
            ...$extra,
        ];
    }

    public function test_a_one_time_person_is_saved_with_the_expense_and_owes_me(): void
    {
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => ' Auto driver ']))
            ->assertRedirect(route('expenses.index'))->assertSessionHasNoErrors();

        $person = Friend::sole();
        $this->assertTrue($person->is_one_time);
        $this->assertSame('Auto driver', $person->name);
        $this->assertSame(100.0, $person->getBalance()['net']);

        $this->get(route('friends.index'))->assertOk()->assertDontSee('>Auto driver<', false)->assertSee('from <a', false);
        $this->get(route('friends.index', ['status' => 'one_time']))->assertOk()->assertSee('>Auto driver<', false)->assertSee('Save as friend');
        $this->get(route('expenses.create'))->assertOk()->assertDontSee('Auto driver');
        $this->get(route('credits.index', ['type' => 'debt']))->assertOk()->assertDontSee('Auto driver');
        $this->get(route('expenses.edit', Expense::sole()))->assertOk()->assertSee('Auto driver (one-time)');
    }

    public function test_already_paid_me_starts_the_split_settled(): void
    {
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun', 'settled' => 1]))
            ->assertSessionHasNoErrors();

        $person = Friend::sole();
        $payment = $person->friendSplits()->sole()->payments()->sole();
        $this->assertSame(0.0, $person->getBalance()['net']);
        $this->assertEquals(100, $payment->amount);
        $this->assertFalse($payment->in_register);
    }

    public function test_a_refused_save_leaves_nobody_behind_and_returns_the_typed_name(): void
    {
        $this->from(route('expenses.create'))
            ->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun'], ['split_paid_by_me_amount' => 250]))
            ->assertRedirect(route('expenses.create'))->assertSessionHasErrors('split_paid_by_me_amount')
            ->assertSessionHasInput('splits.0.friend_id', 'new')->assertSessionHasInput('splits.0.one_time_name', 'Arun');
        $this->assertSame(0, Friend::count());
        $this->assertSame(0, Expense::count());

        // Refused after the split itself was accepted
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun'], [
            'add_group_expense' => 1,
            'group_expenses' => [['amount' => 10, 'payment_method' => 'UPI'], ['amount' => 20, 'payment_method' => 'Cash']],
        ]))->assertSessionHasErrors('group_expenses');
        $this->assertSame(0, Friend::count());

        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => ' ']))
            ->assertSessionHasErrors('splits.0.one_time_name');
        $this->assertSame(0, Friend::count());
    }

    public function test_the_row_switched_off_adds_nobody(): void
    {
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun'], ['has_payers' => 0]))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Friend::count());
        $this->assertEquals(300, Expense::sole()->amount);
    }

    public function test_save_as_friend_keeps_the_balance_and_lists_the_person(): void
    {
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun']));
        $person = Friend::sole();

        $this->from(route('friends.show', $person))->post(route('friends.save-as-friend', $person))->assertRedirect(route('friends.show', $person));

        $this->assertFalse($person->fresh()->is_one_time);
        $this->assertSame(100.0, $person->fresh()->getBalance()['net']);
        $this->get(route('friends.index'))->assertSee('>Arun<', false);
        $this->get(route('expenses.create'))->assertSee('Arun');

        $this->actingAs(User::factory()->create(['is_active' => true]))->post(route('friends.save-as-friend', $person))->assertForbidden();
    }

    public function test_editing_the_expense_can_swap_the_one_time_person(): void
    {
        $this->post(route('expenses.store'), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Arun']));
        $expense = Expense::sole();

        $this->put(route('expenses.update', $expense), $this->expenseWith(['friend_id' => 'new', 'one_time_name' => 'Bala'], ['reason' => 'Wrong name']))
            ->assertSessionHasNoErrors();

        $this->assertSame(['Bala'], Friend::pluck('name')->all());
        $this->assertSame(100.0, Friend::sole()->getBalance()['net']);
    }
}
