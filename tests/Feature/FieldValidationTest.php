<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FoodEntry;
use App\Models\Friend;
use App\Models\Income;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Field-by-field validation: the server rejects everything the browser rejects, and its errors are
 * keyed by field so the shared validation (resources/js/app.js window.formErrors) can show each one
 * under its own field. An expense with no category stays empty and reads "No category", never "Other".
 */
class FieldValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expense_needs_a_category_and_old_ones_without_one_show_no_category(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload(['category_id' => '']))
            ->assertSessionHasErrors(['category_id' => 'Pick a category.']);
        $this->assertDatabaseCount('expenses', 0);

        Expense::create(['user_id' => $user->id, 'amount' => 100, 'date' => now()->toDateString(), 'description' => 'Lunch', 'payment_method' => 'UPI']);

        $this->actingAs($user)->get(route('expenses.index', ['month' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSeeInOrder(['Lunch', 'No category']);
    }

    public function test_a_sub_item_takes_its_parents_category(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload(['amount' => 300, 'description' => 'Shopping']))->assertSessionHasNoErrors();
        $parent = Expense::query()->sole();

        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload(['amount' => 50, 'description' => 'Soap', 'category_id' => '', 'parent_id' => $parent->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($parent->category_id, Expense::query()->where('description', 'Soap')->sole()->category_id);
    }

    public function test_quick_add_expense_category_is_required_and_never_picked_by_itself(): void
    {
        $user = User::factory()->create();
        ExpenseCategory::create(['name' => 'Bills']);

        $html = $this->actingAs($user)->get(route('expenses.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form id="qtab-expense".*?<select name="category_id"[^>]*required[^>]*>\s*<option value="">Choose a category<\/option>/s', $html);
    }

    public function test_change_received_that_is_switched_on_needs_an_amount(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload(['has_change' => '1', 'change_received' => '']))
            ->assertSessionHasErrors(['change_received' => 'Enter the change you got back, or turn Change received off.']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_payment_lines_must_use_each_method_once(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload([
            'payment_method' => 'Split',
            'add_group_expense' => '1',
            'group_expenses' => [['amount' => 60, 'payment_method' => 'UPI'], ['amount' => 40, 'payment_method' => 'UPI']],
        ]))->assertSessionHasErrors('group_expenses.1.payment_method');

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_every_payer_card_needs_a_friend(): void
    {
        $user = User::factory()->create();
        $friend = Friend::create(['user_id' => $user->id, 'name' => 'Sandeep']);

        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload([
            'has_payers' => '1', 'record_as_combination' => '1', 'split_paid_by_me_amount' => 50,
            'splits' => [
                ['friend_id' => $friend->id, 'paid_by_friend_amount' => 50, 'payment_method' => 'UPI'],
                ['friend_id' => '', 'paid_by_friend_amount' => 0, 'payment_method' => 'UPI'],
            ],
        ]))->assertSessionHasErrors(['splits.1.friend_id' => 'Pick each payer, or turn off Record as combination.']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_empty_expense_form_gets_an_error_for_each_required_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), [])
            ->assertSessionHasErrors(['amount', 'description', 'payment_method', 'date']);
    }

    public function test_personal_expense_needs_a_category_and_switched_on_change(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);

        $this->actingAs($user)->post(route('personal-expenses.store'), $this->personalPayload(['category_id' => '']))
            ->assertSessionHasErrors(['category_id' => 'Pick a category.']);

        $this->actingAs($user)->post(route('personal-expenses.store'), $this->personalPayload(['category_id' => $category->id, 'has_change' => '1', 'change_received' => '0']))
            ->assertSessionHasErrors('change_received');

        $this->assertDatabaseCount('personal_expenses', 0);
        $this->assertSame(0, PersonalExpense::query()->count());
    }

    public function test_income_needs_amount_source_and_method_but_not_a_category(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('income.store'), ['date' => now()->toDateString()])
            ->assertSessionHasErrors(['amount', 'source', 'payment_method']);

        $this->actingAs($user)->post(route('income.store'), [
            'amount' => 500, 'source' => 'Salary', 'payment_method' => 'UPI', 'date' => now()->toDateString(), 'category_id' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Income::query()->sole()->category_id);
    }

    public function test_bulk_income_row_with_no_source_is_an_error_not_other(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash'],
            ['type' => 'income', 'date' => $date, 'source' => '', 'amount' => '2000', 'payment_method' => 'UPI'],
        ]])->assertSessionHasErrors(['rows.1.source' => 'Pick a source.']);

        $this->assertDatabaseCount('incomes', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_bulk_expense_and_personal_rows_need_a_category(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'personal', 'date' => $date, 'description' => 'Soap', 'amount' => '40', 'payment_method' => 'Cash'],
        ]])->assertSessionHasErrors('rows.0.category_id');

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash'],
        ]])->assertSessionHasErrors(['rows.0.category_id' => 'Pick a category for this expense.']);
        $this->assertDatabaseCount('expenses', 0);

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash', 'category_id' => $this->anyExpenseCategoryId()],
        ]])->assertSessionHasNoErrors();
        $this->assertNotNull(Expense::query()->sole()->category_id);
    }

    public function test_food_needs_an_item_name_on_its_own_field(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->post(route('food.store'), [
            'date' => now()->toDateString(),
            'items' => [['item_name' => '', 'amount' => 20]],
        ])->assertSessionHasErrors(['items.0.item_name' => 'Enter at least one item name.']);

        $this->assertDatabaseCount('food_entries', 0);
    }

    public function test_food_under_an_expense_needs_the_expense_and_save_and_add_another_reopens_the_form(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->post(route('food.store'), [
            'date' => now()->toDateString(), 'expense_mode' => 'sub_item',
            'items' => [['item_name' => 'Dosa', 'amount' => 60, 'quantity' => 1]],
        ])->assertSessionHasErrors(['parent_expense_id' => 'Pick the expense to put these items under.']);
        $this->assertDatabaseCount('food_entries', 0);

        $this->actingAs($user)->post(route('food.store'), [
            'date' => now()->toDateString(), 'time' => '09:15', 'expense_mode' => 'none', 'is_snack' => '1', 'add_another' => '1',
            'items' => [['item_name' => 'Tea', 'amount' => 15, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('food.index', ['is_snack' => 1, 'add' => 1]));

        $entry = FoodEntry::query()->sole();
        $this->assertTrue((bool) $entry->is_snack);
        $this->assertSame('09:15', substr((string) $entry->time, 0, 5));
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_quick_add_food_saves_its_single_item(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->post(route('food.store'), [
            'date' => now()->toDateString(), 'time' => '10:00',
            'item_name' => 'Tea', 'amount' => '15', 'quantity' => '2', 'is_snack' => '1',
        ])->assertSessionHasNoErrors();

        $entry = FoodEntry::query()->sole();
        $this->assertSame('Tea', $entry->item_name);
        $this->assertSame(15.0, (float) $entry->amount);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_money_back_above_the_net_amount_is_rejected_on_the_amount_field(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('expenses.store'), $this->expensePayload(['amount' => 100]))->assertSessionHasNoErrors();
        $expense = Expense::query()->sole();

        $this->actingAs($user)->post(route('money-back.expense', $expense), [
            'kind' => MoneyBack::KIND_REFUND, 'amount' => 150, 'payment_method' => 'Cash', 'date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->actingAs($user)->post(route('money-back.expense', $expense), [])
            ->assertSessionHasErrors(['kind', 'amount', 'payment_method', 'date']);

        $this->assertDatabaseCount('money_backs', 0);
    }

    public function test_server_errors_reach_the_page_for_the_shared_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('expenses.create'))
            ->followingRedirects()
            ->post(route('expenses.store'), $this->expensePayload(['amount' => '']))
            ->assertOk()
            ->assertSee('<script type="application/json" id="fe-server">', false)
            ->assertSee('"amount":[', false);

        $this->actingAs($user)->get(route('expenses.create'))
            ->assertDontSee('id="fe-server"', false);
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function expensePayload(array $overrides = []): array
    {
        return [
            'amount' => 100,
            'description' => 'Lunch',
            'payment_method' => 'UPI',
            'date' => now()->toDateString(),
            'time' => '12:30',
            'category_id' => $this->anyExpenseCategoryId(),
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function personalPayload(array $overrides = []): array
    {
        return [
            'amount' => 100,
            'description' => 'Gift for Mother',
            'payment_method' => 'UPI',
            'date' => now()->toDateString(),
            'time' => '12:30',
            'category_id' => $this->anyExpenseCategoryId(),
            ...$overrides,
        ];
    }
}
