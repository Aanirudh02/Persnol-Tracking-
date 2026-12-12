<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\FuelEntry;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use App\Services\DailyRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI redesign part 2: the compact Add / Edit expense form and the personal expense pop-up.
 * Each option row is sent as on/off; a row that is off is never saved.
 */
class CompactExpenseFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_that_are_off_are_not_saved_even_if_their_fields_are_sent(): void
    {
        $user = User::factory()->create();
        $friend = Friend::create(['user_id' => $user->id, 'name' => 'Sandeep']);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'has_gst' => '0', 'gst_amount' => 18,
            'has_change' => '0', 'change_received' => 50, 'change_method' => 'Cash',
            'has_payers' => '0', 'record_as_combination' => '1', 'split_paid_by_me_amount' => 50,
            'splits' => [['friend_id' => $friend->id, 'paid_by_friend_amount' => 50, 'payment_method' => 'UPI']],
            'add_group_expense' => '0', 'group_expenses' => [['amount' => 60, 'payment_method' => 'UPI'], ['amount' => 40, 'payment_method' => 'Cash']],
        ]))->assertSessionHasNoErrors();

        $expense = Expense::query()->sole();
        $this->assertSame(100.0, (float) $expense->amount);
        $this->assertSame(0.0, (float) $expense->gst_amount);
        $this->assertNull($expense->change_received);
        $this->assertSame('UPI', $expense->payment_method);
        $this->assertSame('me', $expense->paid_by_type);
        $this->assertDatabaseCount('friend_splits', 0);
    }

    public function test_split_payment_type_and_the_more_than_one_method_row_are_one_switch(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'payment_method' => 'Split',
            'add_group_expense' => '0',
        ]))->assertSessionHasErrors('payment_method');

        $this->assertDatabaseCount('expenses', 0);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'payment_method' => 'Split',
            'add_group_expense' => '1',
            'group_expenses' => [['amount' => 60, 'payment_method' => 'UPI'], ['amount' => 40, 'payment_method' => 'Cash']],
        ]))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['UPI', 'Cash'], Expense::query()->pluck('payment_method')->all());
    }

    public function test_payment_lines_can_add_up_to_the_whole_bill_including_gst(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'amount' => 1000,
            'has_gst' => '1', 'gst_amount' => 180,
            'payment_method' => 'Split',
            'add_group_expense' => '1',
            'group_expenses' => [['amount' => 708, 'payment_method' => 'UPI'], ['amount' => 472, 'payment_method' => 'Cash']],
        ]))->assertSessionHasNoErrors();

        $rows = Expense::query()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(1000.0, round((float) $rows->sum('amount'), 2));
        $this->assertSame(180.0, round((float) $rows->sum('gst_amount'), 2));
        $this->assertEqualsWithDelta(708.0, $rows[0]->totalAmount(), 0.02);
        $this->assertEqualsWithDelta(472.0, $rows[1]->totalAmount(), 0.02);
    }

    public function test_combination_row_saves_each_payer_with_their_method_and_registers_what_i_paid(): void
    {
        $user = User::factory()->create();
        $friend = Friend::create(['user_id' => $user->id, 'name' => 'Sandeep']);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'amount' => 300,
            'has_payers' => '1', 'record_as_combination' => '1',
            'split_paid_by_me_amount' => 200,
            'splits' => [['friend_id' => $friend->id, 'paid_by_friend_amount' => 100, 'payment_method' => 'Cash']],
        ]))->assertSessionHasNoErrors();

        $expense = Expense::query()->sole();
        $this->assertSame(200.0, $expense->totalAmount());
        $this->assertSame('split', $expense->paid_by_type);
        $this->assertDatabaseHas('friend_splits', ['expense_id' => $expense->id, 'friend_id' => $friend->id, 'payment_method' => 'Cash']);
    }

    public function test_change_row_keeps_the_real_cost_and_saves_how_the_change_came_back(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'amount' => 250,
            'has_change' => '1', 'change_received' => 50, 'change_method' => 'Cash',
        ]))->assertSessionHasNoErrors();

        $expense = Expense::query()->sole();
        $this->assertSame(250.0, (float) $expense->amount);
        $this->assertSame(50.0, (float) $expense->change_received);
        $this->assertSame('Cash', $expense->change_method);
    }

    public function test_a_new_subcategory_is_created_only_when_the_expense_is_saved(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College', 'color' => '#8b5cf6']);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'description' => '',
            'category_id' => $college->id,
            'new_subcategory' => 'Lab fees',
        ]))->assertSessionHasErrors('description');
        $this->assertDatabaseMissing('expense_categories', ['name' => 'Lab fees']);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'category_id' => $college->id,
            'new_subcategory' => 'Lab fees',
        ]))->assertSessionHasNoErrors();

        $sub = ExpenseCategory::query()->where('name', 'Lab fees')->sole();
        $this->assertSame($college->id, $sub->parent_id);
        $this->assertSame($sub->id, Expense::query()->sole()->category_id);
    }

    public function test_fuel_is_logged_only_for_a_petrol_or_fuel_category(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $petrol = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Petrol']);

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'category_id' => $food->id, 'log_fuel' => '1', 'fuel_litres' => 1,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(0, FuelEntry::query()->count());

        $this->actingAs($user)->post(route('expenses.store'), $this->normalPayload([
            'category_id' => $petrol->id, 'log_fuel' => '1', 'fuel_litres' => 1,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, FuelEntry::query()->count());
    }

    public function test_personal_expense_saves_payment_lines_with_change_on_one_line(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);

        $this->actingAs($user)->post(route('personal-expenses.store'), $this->personalPayload($category, [
            'amount' => 480, 'has_gst' => '1', 'gst_amount' => 20,
            'payment_method' => 'Split', 'add_group_expense' => '1',
            'group_expenses' => [
                ['amount' => 300, 'payment_method' => 'UPI'],
                ['amount' => 250, 'payment_method' => 'Cash', 'change' => 50],
            ],
        ]))->assertSessionHasNoErrors();

        $expense = PersonalExpense::query()->sole();
        $this->assertSame('UPI + Cash', $expense->payment_method);
        $this->assertSame(500.0, $expense->totalAmount());
        $this->assertSame(50.0, (float) $expense->change_received);
        $this->assertSame('Cash', $expense->change_method);
        $this->assertSame([['UPI', 300.0, null], ['Cash', 200.0, 50.0]], $expense->paymentLines
            ->map(fn ($line) => [$line->payment_method, (float) $line->amount, $line->change_received === null ? null : (float) $line->change_received])->all());
    }

    public function test_personal_payment_lines_must_add_up_to_the_bill_and_need_two_lines(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);

        $this->actingAs($user)->post(route('personal-expenses.store'), $this->personalPayload($category, [
            'amount' => 500, 'payment_method' => 'Split', 'add_group_expense' => '1',
            'group_expenses' => [['amount' => 300, 'payment_method' => 'UPI'], ['amount' => 100, 'payment_method' => 'Cash']],
        ]))->assertSessionHasErrors('group_expenses');

        $this->actingAs($user)->post(route('personal-expenses.store'), $this->personalPayload($category, [
            'amount' => 500, 'payment_method' => 'Split', 'add_group_expense' => '1',
            'group_expenses' => [['amount' => 500, 'payment_method' => 'UPI']],
        ]))->assertSessionHasErrors('group_expenses');

        $this->assertDatabaseCount('personal_expenses', 0);
        $this->assertDatabaseCount('personal_expense_payment_lines', 0);
    }

    public function test_also_record_as_normal_keeps_one_linked_expense_that_the_register_splits_by_method(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);
        $date = now()->toDateString();
        $register = fn (): array => app(DailyRegisterService::class)->getRegisterForDate($user, $date)['categories'];
        $cashBefore = $register()['Cash']['outflow'];
        $upiBefore = $register()['UPI']['outflow'];

        $payload = $this->personalPayload($category, [
            'amount' => 500, 'date' => $date, 'payment_method' => 'Split', 'add_group_expense' => '1',
            'record_as_normal_expense' => '1',
            'group_expenses' => [['amount' => 300, 'payment_method' => 'UPI'], ['amount' => 200, 'payment_method' => 'Cash']],
        ]);
        $this->actingAs($user)->post(route('personal-expenses.store'), $payload)->assertSessionHasNoErrors();

        $personal = PersonalExpense::query()->sole();
        $linked = Expense::query()->sole();
        $this->assertSame($linked->id, $personal->expense_id);
        $this->assertSame('UPI + Cash', $linked->payment_method);
        $this->assertSame(['UPI' => 300.0, 'Cash' => 200.0], $linked->paymentBreakdownAmounts());
        $this->assertEqualsWithDelta($upiBefore + 300, $register()['UPI']['outflow'], 0.001);
        $this->assertEqualsWithDelta($cashBefore + 200, $register()['Cash']['outflow'], 0.001);

        // Editing the lines keeps the one linked expense in step
        $this->actingAs($user)->put(route('personal-expenses.update', $personal), [...$payload,
            'group_expenses' => [['amount' => 400, 'payment_method' => 'UPI'], ['amount' => 100, 'payment_method' => 'Cash']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['UPI' => 400.0, 'Cash' => 100.0], Expense::query()->sole()->paymentBreakdownAmounts());

        // Turning the row off: one method again, the lines are gone
        $this->actingAs($user)->put(route('personal-expenses.update', $personal), [...$payload,
            'payment_method' => 'UPI', 'add_group_expense' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('personal_expense_payment_lines', 0);
        $this->assertSame('UPI', $personal->refresh()->payment_method);
        $this->assertSame(['UPI' => 500.0], Expense::query()->sole()->paymentBreakdownAmounts());
    }

    public function test_a_form_without_the_row_leaves_saved_payment_lines_alone(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);
        $payload = $this->personalPayload($category, [
            'amount' => 500, 'payment_method' => 'Split', 'add_group_expense' => '1',
            'group_expenses' => [['amount' => 300, 'payment_method' => 'UPI'], ['amount' => 200, 'payment_method' => 'Cash']],
        ]);
        $this->actingAs($user)->post(route('personal-expenses.store'), $payload)->assertSessionHasNoErrors();
        $personal = PersonalExpense::query()->sole();

        $this->actingAs($user)->put(route('personal-expenses.update', $personal), $this->personalPayload($category, [
            'amount' => 500, 'payment_method' => 'UPI + Cash', 'description' => 'Renamed',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, $personal->paymentLines()->count());
        $this->assertSame('UPI + Cash', $personal->refresh()->payment_method);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function normalPayload(array $overrides = []): array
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
    private function personalPayload(PersonalExpenseCategory $category, array $overrides = []): array
    {
        return [
            'category_id' => $category->id,
            'amount' => 100,
            'description' => 'Gift for Mother',
            'payment_method' => 'UPI',
            'date' => now()->toDateString(),
            'time' => '12:30',
            'category_id' => $this->anyExpenseCategoryId(),
            ...$overrides,
        ];
    }

    private function personalCategory(User $user): PersonalExpenseCategory
    {
        return PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
    }
}
