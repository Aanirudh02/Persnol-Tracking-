<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FoodCategory;
use App\Models\FoodEntry;
use App\Models\Friend;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\IncomeExpenseTally;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\Saving;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinanceEnhancementsAndDeepTestingTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']);
        $user->roles()->attach($role);

        return $user;
    }

    public function test_credit_can_be_recorded_as_expense(): void
    {
        $user = $this->createAdminUser();
        $friend = Friend::create([
            'user_id' => $user->id,
            'name' => 'Kiran',
            'role' => 'Friend',
        ]);
        $cat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Repayment',
            'icon' => 'banknotes',
            'color' => '#10b981',
        ]);

        $credit = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'credit',
            'amount' => 200,
            'amount_paid' => 0,
            'status' => 'yet_to_pay',
            'date' => '2026-09-30',
            'description' => 'Borrowed for dinner',
            'source' => 'manual',
        ]);

        $response = $this->actingAs($user)->post(route('credits.record-as-expense', $credit), [
            'amount' => 200,
            'date' => '2026-09-30',
            'payment_method' => 'UPI',
        ]);

        $response->assertRedirect();
        $credit->refresh();
        $this->assertSame('fully_paid', $credit->status);
        $this->assertEquals(200.0, (float) $credit->amount_paid);
        $this->assertNotNull($credit->linked_expense_id);

        $expense = Expense::find($credit->linked_expense_id);
        $this->assertNotNull($expense);
        $this->assertEquals(200.0, (float) $expense->amount);
        $this->assertSame('UPI', $expense->payment_method);
    }

    public function test_credit_can_be_recorded_as_personal_expense(): void
    {
        $user = $this->createAdminUser();
        $friend = Friend::create([
            'user_id' => $user->id,
            'name' => 'Divakar',
            'role' => 'Friend',
        ]);
        $pcat = PersonalExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Personal Repayment',
            'icon' => 'user',
            'color' => '#8b5cf6',
        ]);

        $credit = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'credit',
            'amount' => 200,
            'amount_paid' => 150,
            'status' => 'partially_paid',
            'date' => '2026-09-30',
            'description' => 'Borrowed for lunch',
            'source' => 'manual',
        ]);

        $response = $this->actingAs($user)->post(route('credits.record-as-personal-expense', $credit), [
            'amount' => 150,
            'category_id' => $pcat->id,
            'classification' => 'necessary',
            'date' => '2026-09-30',
            'payment_method' => 'UPI',
        ]);

        $response->assertRedirect();
        $personalExp = PersonalExpense::where('user_id', $user->id)->first();
        $this->assertNotNull($personalExp);
        $this->assertEquals(150.0, (float) $personalExp->amount);
        $this->assertSame('UPI', $personalExp->payment_method);
        $this->assertSame($pcat->id, $personalExp->category_id);
    }

    public function test_debit_can_be_recorded_as_income(): void
    {
        $user = $this->createAdminUser();
        $friend = Friend::create([
            'user_id' => $user->id,
            'name' => 'Varun',
            'role' => 'Friend',
        ]);
        $cat = IncomeCategory::create([
            'user_id' => $user->id,
            'name' => 'Debt Returned',
            'icon' => 'currency-rupee',
            'color' => '#6366f1',
        ]);

        $debit = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'debt',
            'amount' => 350,
            'amount_paid' => 0,
            'status' => 'yet_to_pay',
            'date' => '2026-09-30',
            'description' => 'Lent for cab',
            'source' => 'manual',
        ]);

        $response = $this->actingAs($user)->post(route('credits.record-as-income', $debit), [
            'amount' => 350,
            'date' => '2026-09-30',
            'payment_method' => 'Cash',
        ]);

        $response->assertRedirect();
        $debit->refresh();
        $this->assertSame('fully_paid', $debit->status);
        $this->assertEquals(350.0, (float) $debit->amount_paid);
        $this->assertNotNull($debit->linked_income_id);

        $income = Income::find($debit->linked_income_id);
        $this->assertNotNull($income);
        $this->assertEquals(350.0, (float) $income->amount);
        $this->assertSame('Cash', $income->payment_method);
    }

    public function test_credit_can_be_settled_with_discount_or_forgiveness(): void
    {
        $user = $this->createAdminUser();
        $friend = Friend::create([
            'user_id' => $user->id,
            'name' => 'Ravi',
            'role' => 'Friend',
        ]);

        $credit = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'credit',
            'amount' => 200,
            'amount_paid' => 0,
            'status' => 'yet_to_pay',
            'date' => '2026-09-30',
            'description' => 'Dinner split',
            'source' => 'manual',
        ]);

        $response = $this->actingAs($user)->post(route('credits.settle-discounted', $credit), [
            'settled_amount' => 150,
            'discount_amount' => 50,
            'paid_on' => '2026-09-30',
            'notes' => 'Settled mutually for ₹150',
        ]);

        $response->assertRedirect();
        $credit->refresh();
        $this->assertSame('fully_paid', $credit->status);
        $this->assertTrue((bool) $credit->is_settled_discounted);
        $this->assertEquals(150.0, (float) $credit->amount_paid);
        $this->assertEquals(50.0, (float) $credit->settled_discount_amount);
        $this->assertStringContainsString('Settlement Note', $credit->notes);

        // Test settling with 0 payment and no notes field submitted (exact Render scenario)
        $credit2 = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'credit',
            'amount' => 200,
            'amount_paid' => 150,
            'status' => 'partially_paid',
            'date' => '2026-09-30',
            'description' => 'Remaining 50 forgiven',
            'source' => 'manual',
        ]);

        $response2 = $this->actingAs($user)->post(route('credits.settle-discounted', $credit2), [
            'settled_amount' => 0,
            'discount_amount' => 50,
            'paid_on' => '2026-09-30',
        ]);

        $response2->assertRedirect();
        $credit2->refresh();
        $this->assertSame('fully_paid', $credit2->status);
        $this->assertTrue((bool) $credit2->is_settled_discounted);
        $this->assertEquals(50.0, (float) $credit2->settled_discount_amount);
    }

    public function test_credit_can_be_filed_as_personal_expense_and_renders_warning_if_deleted(): void
    {
        $user = $this->createAdminUser();
        $friend = Friend::create([
            'user_id' => $user->id,
            'name' => 'Divakar',
            'role' => 'Friend',
        ]);

        $credit = CreditDebt::create([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'type' => 'credit',
            'amount' => 200,
            'amount_paid' => 150,
            'status' => 'partially_paid',
            'date' => '2026-09-28',
            'description' => 'Review lunch',
            'source' => 'manual',
        ]);

        $category = PersonalExpenseCategory::create([
            'name' => 'Food & Dining',
            'user_id' => $user->id,
        ]);

        // File as personal expense
        $response = $this->actingAs($user)->post(route('credits.record-as-personal-expense', $credit), [
            'amount' => 150,
            'date' => '2026-09-28',
            'category_id' => $category->id,
            'classification' => 'necessary',
            'payment_method' => 'UPI',
        ]);

        $response->assertRedirect();
        $credit->refresh();
        $this->assertNotNull($credit->linked_personal_expense_id);

        $personalExpense = PersonalExpense::find($credit->linked_personal_expense_id);
        $this->assertNotNull($personalExpense);
        $this->assertEquals('2026-09-28', $personalExpense->date->toDateString());
        $this->assertEquals(150.0, (float) $personalExpense->amount);

        // View index - verify it shows "Recorded as personal expense"
        $indexResponse = $this->actingAs($user)->get(route('credits.index', ['type' => 'credit']));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Recorded as personal expense');

        // Delete the personal expense to simulate user deleting the expense
        $personalExpense->delete();

        // View index again - verify warning badge is shown
        $indexResponseAfterDelete = $this->actingAs($user)->get(route('credits.index', ['type' => 'credit']));
        $indexResponseAfterDelete->assertOk();
        $indexResponseAfterDelete->assertSee('was deleted.');
    }

    public function test_savings_module_full_lifecycle(): void
    {
        $user = $this->createAdminUser();

        // 1. Create a saving record
        $response = $this->actingAs($user)->post(route('savings.store'), [
            'amount' => 10000,
            'source' => 'Bank Transfer',
            'goal_or_category' => 'Emergency Fund',
            'saved_date' => '2026-09-30',
            'notes' => 'Initial allocation',
        ]);
        $response->assertRedirect();

        $saving = Saving::where('user_id', $user->id)->first();
        $this->assertNotNull($saving);
        $this->assertEquals(10000.0, (float) $saving->amount);

        // 2. Withdraw from saving fund
        $response = $this->actingAs($user)->post(route('savings.withdraw', $saving), [
            'withdraw_amount' => 2500,
            'notes' => 'Medical test',
        ]);
        $response->assertRedirect();
        $saving->refresh();
        $this->assertEquals(2500.0, (float) $saving->withdrawn_amount);
        $this->assertEquals(7500.0, $saving->netAvailable());

        // 3. View savings page
        $response = $this->actingAs($user)->get(route('savings.index'));
        $response->assertOk();
        $response->assertSee('Emergency Fund');
    }

    public function test_income_expense_tallying(): void
    {
        $user = $this->createAdminUser();
        $cat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Groceries',
            'icon' => 'shopping-cart',
            'color' => '#10b981',
        ]);
        $incomeCat = IncomeCategory::create([
            'user_id' => $user->id,
            'name' => 'Monthly Salary',
            'icon' => 'briefcase',
            'color' => '#6366f1',
        ]);

        $income = Income::create([
            'user_id' => $user->id,
            'category_id' => $incomeCat->id,
            'amount' => 20000,
            'source' => 'Salary',
            'date' => '2026-09-01',
            'description' => 'September Pay',
            'payment_method' => 'Bank',
        ]);

        $expense = Expense::create([
            'user_id' => $user->id,
            'category_id' => $cat->id,
            'amount' => 3000,
            'date' => '2026-09-05',
            'description' => 'Supermarket items',
            'payment_method' => 'Bank',
        ]);

        // Verify income show page renders 200 OK (no 500 error)
        $showResponse = $this->actingAs($user)->get(route('income.show', $income));
        $showResponse->assertOk();
        $showResponse->assertSee('Income Stream');

        // Tally expense against income
        $response = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_id' => $expense->id,
            'allocated_amount' => 3000,
            'notes' => 'Funded by salary',
        ]);
        $response->assertRedirect();

        $this->assertEquals(3000.0, $income->talliedAmount());
        $this->assertEquals(17000.0, $income->untalliedAmount());

        $tally = IncomeExpenseTally::where('income_id', $income->id)->first();
        $this->assertNotNull($tally);

        // Untally expense
        $response = $this->actingAs($user)->delete(route('income.untally', [$income, $tally]));
        $response->assertRedirect();
        $this->assertEquals(0.0, $income->talliedAmount());
    }

    public function test_bulk_income_tally_allocates_full_amount_only_to_matching_payment_method_expenses(): void
    {
        $user = $this->createAdminUser();
        $category = ExpenseCategory::query()->create([
            'user_id' => $user->id,
            'name' => 'Groceries',
            'icon' => 'shopping-cart',
            'color' => '#10b981',
        ]);
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 150,
            'source' => 'Salary',
            'date' => '2026-09-10',
            'payment_method' => 'UPI',
        ]);
        $firstExpense = Expense::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 80,
            'date' => '2026-09-05',
            'description' => 'First UPI expense',
            'payment_method' => 'UPI',
        ]);
        $otherExpense = Expense::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 50,
            'date' => '2026-09-06',
            'description' => 'Second UPI expense',
            'payment_method' => 'UPI',
        ]);
        $cashExpense = Expense::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 10,
            'date' => '2026-09-07',
            'description' => 'Cash expense',
            'payment_method' => 'Cash',
        ]);

        $response = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_ids' => [$firstExpense->id, $otherExpense->id],
            'notes' => 'Funded from salary',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('income_expense_tallies', [
            'income_id' => $income->id,
            'expense_id' => $firstExpense->id,
            'allocated_amount' => 80,
        ]);
        $this->assertDatabaseHas('income_expense_tallies', [
            'income_id' => $income->id,
            'expense_id' => $otherExpense->id,
            'allocated_amount' => 50,
        ]);
        $this->assertDatabaseMissing('income_expense_tallies', [
            'income_id' => $income->id,
            'expense_id' => $cashExpense->id,
        ]);
        $this->assertSame(130.0, $income->fresh()->talliedAmount());
    }

    public function test_income_tally_shows_matching_tallied_expenses_as_full_and_read_only(): void
    {
        // In the evening every page asks about sleep, with its own value="2"
        $this->travelTo('2026-09-10 12:00:00');
        $user = $this->createAdminUser();
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 150,
            'source' => 'UPI income',
            'date' => '2026-09-10',
            'payment_method' => 'UPI',
        ]);
        $previousIncome = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 100,
            'source' => 'Earlier UPI income',
            'date' => '2026-09-09',
            'payment_method' => 'UPI',
        ]);
        $matchingExpense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 80,
            'date' => '2026-09-05',
            'description' => 'Already tallied UPI expense',
            'payment_method' => 'UPI',
        ]);
        $differentMethodExpense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 30,
            'date' => '2026-09-06',
            'description' => 'Cash expense excluded from UPI',
            'payment_method' => 'Cash',
        ]);
        IncomeExpenseTally::query()->create([
            'user_id' => $user->id,
            'income_id' => $previousIncome->id,
            'expense_id' => $matchingExpense->id,
            'allocated_amount' => 80,
        ]);

        $this->actingAs($user)->get(route('income.show', $income))
            ->assertOk()
            ->assertDontSee('Already tallied UPI expense')
            ->assertSee('Show fully tallied (1)');

        $response = $this->actingAs($user)->get(route('income.show', [$income, 'show_tallied' => 1]));

        $response->assertSee('Already tallied UPI expense');
        $response->assertSee('₹80.00');
        $response->assertSee('value="'.$matchingExpense->id.'"', false);
        $response->assertSee('aria-label="Already tallied expense"', false);
        $response->assertSee('disabled', false);
        $response->assertDontSee('Cash expense excluded from UPI');
        $response->assertDontSee('value="'.$differentMethodExpense->id.'"', false);
    }

    public function test_confirmed_partial_tally_lets_a_second_income_cover_the_remaining_amount(): void
    {
        $user = $this->createAdminUser();
        [$firstIncome, $secondIncome] = array_map(fn (string $source): Income => Income::query()->create([
            'user_id' => $user->id,
            'amount' => 100,
            'source' => $source,
            'date' => '2026-09-10',
            'payment_method' => 'Cash',
        ]), ['Pocket Money', 'Gift']);
        $expense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 200,
            'date' => '2026-09-05',
            'description' => 'Bakery snacks',
            'payment_method' => 'Cash',
        ]);

        $this->actingAs($user)
            ->post(route('income.tally', $firstIncome), ['expense_ids' => [$expense->id]])
            ->assertInvalid(['expense_ids' => 'The selected amount is greater than the income amount still available to tally.']);
        $this->assertDatabaseMissing('income_expense_tallies', ['expense_id' => $expense->id]);

        $this->actingAs($user)
            ->post(route('income.tally', $firstIncome), ['expense_ids' => [$expense->id], 'confirm_partial' => 1])
            ->assertValid();
        $this->assertSame(100.0, $expense->fresh()->untalliedAmount());

        $this->actingAs($user)
            ->get(route('income.show', $secondIncome))
            ->assertSeeInOrder(['₹100.00 tallied of ₹200.00', '₹100.00 remaining', 'Pocket Money'])
            ->assertSee('name="expense_ids[]"', false);

        $this->actingAs($user)
            ->post(route('income.tally', $secondIncome), ['expense_ids' => [$expense->id]])
            ->assertValid();
        $this->assertSame(0.0, $expense->fresh()->untalliedAmount());
        $this->assertSame(100.0, $secondIncome->fresh()->talliedAmount());
    }

    public function test_confirmed_partial_tally_covers_oldest_first_and_rejects_unfunded_expenses(): void
    {
        $user = $this->createAdminUser();
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 100,
            'source' => 'Pocket Money',
            'date' => '2026-09-10',
            'payment_method' => 'Cash',
        ]);
        [$newest, $middle, $oldest] = array_map(fn (array $row): Expense => Expense::query()->create([
            'user_id' => $user->id,
            'amount' => $row[0],
            'date' => $row[1],
            'description' => 'Expense on '.$row[1],
            'payment_method' => 'Cash',
        ]), [[10, '2026-09-07'], [80, '2026-09-06'], [60, '2026-09-05']]);

        $this->actingAs($user)
            ->post(route('income.tally', $income), ['expense_ids' => [$newest->id, $middle->id, $oldest->id], 'confirm_partial' => 1])
            ->assertInvalid(['expense_ids' => 'The income runs out before every selected expense is reached. Select fewer expenses.']);
        $this->assertDatabaseMissing('income_expense_tallies', ['income_id' => $income->id]);

        $this->actingAs($user)
            ->post(route('income.tally', $income), ['expense_ids' => [$middle->id, $oldest->id], 'confirm_partial' => 1])
            ->assertValid();
        $this->assertSame(0.0, $oldest->fresh()->untalliedAmount());
        $this->assertSame(40.0, $middle->fresh()->untalliedAmount());
    }

    public function test_income_tally_rejects_the_same_income_twice_on_one_expense(): void
    {
        $user = $this->createAdminUser();
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 100,
            'source' => 'Current UPI income',
            'date' => '2026-09-10',
            'payment_method' => 'UPI',
        ]);
        $expense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 80,
            'date' => '2026-09-05',
            'description' => 'Previously tallied expense',
            'payment_method' => 'UPI',
        ]);
        IncomeExpenseTally::query()->create([
            'user_id' => $user->id,
            'income_id' => $income->id,
            'expense_id' => $expense->id,
            'allocated_amount' => 20,
        ]);

        $response = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_id' => $expense->id,
            'allocated_amount' => 10,
        ]);

        $response->assertInvalid([
            'expense_id' => 'This income is already tallied against a selected expense.',
        ]);
        $this->assertDatabaseCount('income_expense_tallies', 1);
    }

    public function test_income_tally_rejects_an_expense_with_a_different_payment_method(): void
    {
        $user = $this->createAdminUser();
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 100,
            'source' => 'UPI income',
            'date' => '2026-09-10',
            'payment_method' => 'UPI',
        ]);
        $cashExpense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 30,
            'date' => '2026-09-06',
            'description' => 'Cash expense',
            'payment_method' => 'Cash',
        ]);

        $response = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_id' => $cashExpense->id,
            'allocated_amount' => 30,
        ]);

        $response->assertInvalid([
            'expense_id' => 'Choose only your own active, non-voluntary expenses that match this income’s payment method.',
        ]);
        $this->assertDatabaseMissing('income_expense_tallies', [
            'income_id' => $income->id,
            'expense_id' => $cashExpense->id,
        ]);
    }

    public function test_bulk_income_tally_rejects_over_budget_and_cross_user_expenses_without_writes(): void
    {
        $user = $this->createAdminUser();
        $otherUser = User::factory()->create();
        $income = Income::query()->create([
            'user_id' => $user->id,
            'amount' => 50,
            'source' => 'Allowance',
            'date' => '2026-09-10',
            'payment_method' => 'Cash',
        ]);
        $ownExpense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 30,
            'date' => '2026-09-05',
            'description' => 'Own expense',
            'payment_method' => 'Cash',
        ]);
        $overBudgetExpense = Expense::query()->create([
            'user_id' => $user->id,
            'amount' => 25,
            'date' => '2026-09-06',
            'description' => 'Expense over available income',
            'payment_method' => 'Cash',
        ]);
        $foreignExpense = Expense::query()->create([
            'user_id' => $otherUser->id,
            'amount' => 10,
            'date' => '2026-09-07',
            'description' => 'Another user expense',
            'payment_method' => 'Cash',
        ]);

        $overBudgetResponse = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_ids' => [$ownExpense->id, $overBudgetExpense->id],
        ]);

        $overBudgetResponse->assertInvalid([
            'expense_ids' => 'The selected amount is greater than the income amount still available to tally.',
        ]);
        $this->assertDatabaseMissing('income_expense_tallies', ['income_id' => $income->id]);

        $crossUserResponse = $this->actingAs($user)->post(route('income.tally', $income), [
            'expense_ids' => [$ownExpense->id, $foreignExpense->id],
        ]);

        $crossUserResponse->assertInvalid([
            'expense_ids' => 'Choose only your own active, non-voluntary expenses that match this income’s payment method.',
        ]);
        $this->assertDatabaseMissing('income_expense_tallies', ['income_id' => $income->id]);
    }

    public function test_food_store_with_dynamic_items_and_gst(): void
    {
        $user = $this->createAdminUser();
        $foodCat = FoodCategory::create([
            'user_id' => $user->id,
            'name' => 'Breakfast',
        ]);

        $response = $this->actingAs($user)->post(route('food.store'), [
            'item_count' => 2,
            'items' => [
                ['item_name' => 'Masala Dosa', 'category_id' => $foodCat->id, 'quantity' => 2, 'amount' => 120],
                ['item_name' => 'Filter Coffee', 'category_id' => $foodCat->id, 'quantity' => 1, 'amount' => 30],
            ],
            'gst_amount' => 7.50,
            'date' => '2026-09-30',
            'expense_mode' => 'separate',
            'payment_method' => 'UPI',
        ]);

        $response->assertRedirect();
        $entries = FoodEntry::where('user_id', $user->id)->get();
        $this->assertCount(2, $entries);
        $this->assertEquals(150.0, (float) $entries->sum('amount'));
        $this->assertEquals(7.50, (float) $entries->sum('gst_amount'));
    }

    public function test_daily_balance_manual_adjustment(): void
    {
        $user = $this->createAdminUser();

        $response = $this->actingAs($user)->post(route('daily-balances.update'), [
            'date' => now()->toDateString(),
            'manual_adjustment' => 250,
            'notes' => 'Found extra cash in wallet',
        ]);
        $response->assertRedirect();

        $response = $this->actingAs($user)->get(route('daily-balances.index'));
        $response->assertOk();
    }

    public function test_dashboard_chart_data_endpoint(): void
    {
        $user = $this->createAdminUser();

        foreach (['7d', 'week', 'month', 'year'] as $range) {
            $response = $this->actingAs($user)->get(route('dashboard.chart-data', ['range' => $range]));
            $response->assertOk();
            $response->assertJsonStructure(['labels', 'data', 'range', 'total']);
        }
    }

    public function test_petrol_statement_page(): void
    {
        $user = $this->createAdminUser();
        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Activa 6G',
            'type' => 'scooter',
        ]);

        FuelEntry::create([
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'date' => '2026-09-15',
            'amount' => 500,
            'litres' => 4.8,
            'price_per_litre' => 104.16,
            'odometer_reading' => 12500,
            'payment_method' => 'UPI',
        ]);

        $response = $this->actingAs($user)->get(route('petrol.statement', [
            'from_date' => '2026-09-01',
            'to_date' => '2026-09-30',
        ]));
        $response->assertOk();
        $response->assertSee('Petrol &amp; Fuel Statement', false);
    }

    public function test_cloudinary_tester_endpoint(): void
    {
        $user = $this->createAdminUser();

        Http::fake([
            'api.cloudinary.com/*' => Http::response([
                'secure_url' => 'https://res.cloudinary.com/dh5wd8etl/image/upload/v1/test_connection/test.png',
                'public_id' => 'test_connection/test',
            ], 200),
        ]);

        config([
            'services.cloudinary.cloud_name' => 'test_cloud',
            'services.cloudinary.api_key' => '123456',
            'services.cloudinary.api_secret' => 'abcdef',
        ]);

        $response = $this->actingAs($user)->post(route('settings.test-cloudinary'));
        $response->assertRedirect();
        $response->assertSessionHas('success');
    }
}
