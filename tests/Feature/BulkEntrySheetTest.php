<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use App\Services\DailyRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI redesign part 3: the Bulk add sheet (Expense / Personal / Income / All in one views).
 * Every row is saved together or none are; fields of another row type are never saved.
 */
class BulkEntrySheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_sheet_opens_on_all_in_one_with_income_defaulting_to_tally_current_expenses(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College']);
        ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Xerox', 'parent_id' => $college->id]);

        $this->actingAs($user)->get(route('bulk-entry.create'))
            ->assertOk()
            ->assertSee('data-bulk-entry', false)
            ->assertSee('data-view="all" class="on"', false)
            ->assertSee('<option value="tally_current" selected>Tally current expenses</option>', false)
            ->assertSee('data-parent-id="'.$college->id.'"', false)
            ->assertSee('Tallied to current expenses')
            ->assertSee('Change received');
    }

    public function test_a_mixed_batch_saves_every_type_and_moves_the_register_by_what_left_the_wallet(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $family = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
        $date = now()->toDateString();
        $before = $this->register($user, $date);

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'date' => $date, 'description' => 'Tea', 'category_id' => $food->id, 'amount' => '20', 'payment_method' => 'Cash'],
            ['type' => 'personal', 'date' => $date, 'description' => 'Snacks for family', 'category_id' => $family->id, 'amount' => '180', 'payment_method' => 'UPI', 'done_by' => 'Me', 'done_to' => 'Family (all)', 'add_to_main' => '1'],
            ['type' => 'personal', 'date' => $date, 'description' => 'Dad paid himself', 'category_id' => $family->id, 'amount' => '75', 'payment_method' => 'UPI', 'add_to_main' => '0'],
            ['type' => 'income', 'date' => $date, 'source' => 'Other', 'description' => 'Pocket money', 'amount' => '2000', 'payment_method' => 'UPI', 'tally_mode' => 'tally_current'],
        ]])->assertRedirect(route('bulk-entry.create'))->assertSessionHas('success');

        $this->assertSame(['Tea', '[Personal] Snacks for family'], Expense::query()->orderBy('id')->pluck('description')->all());
        $this->assertSame(2, PersonalExpense::query()->count());
        $this->assertNull(PersonalExpense::query()->where('description', 'Dad paid himself')->value('expense_id'));
        $this->assertSame('Family (all)', PersonalExpense::query()->where('description', 'Snacks for family')->value('done_to'));
        $this->assertSame('tally_current', Income::query()->sole()->tally_mode);

        $after = $this->register($user, $date);
        $this->assertEqualsWithDelta($before['Cash']['closing'] - 20, $after['Cash']['closing'], 0.001);
        $this->assertEqualsWithDelta($before['UPI']['closing'] + 2000 - 180, $after['UPI']['closing'], 0.001);
    }

    public function test_change_received_keeps_the_real_cost_and_stores_the_method_only_when_it_differs(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();
        $before = $this->register($user, $date);

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Notes', 'amount' => '250', 'payment_method' => 'Cash', 'change_received' => '50', 'change_method' => 'Cash'],
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Pen', 'amount' => '30', 'payment_method' => 'Cash', 'change_received' => '20', 'change_method' => 'UPI'],
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Auto', 'amount' => '60', 'payment_method' => 'Cash', 'change_received' => '', 'change_method' => 'UPI'],
        ]])->assertSessionHasNoErrors();

        $notes = Expense::query()->where('description', 'Notes')->sole();
        $this->assertSame(250.0, (float) $notes->amount);
        $this->assertSame(50.0, (float) $notes->change_received);
        $this->assertNull($notes->change_method);
        $pen = Expense::query()->where('description', 'Pen')->sole();
        $this->assertSame(20.0, (float) $pen->change_received);
        $this->assertSame('UPI', $pen->change_method);
        $auto = Expense::query()->where('description', 'Auto')->sole();
        $this->assertNull($auto->change_received);
        $this->assertNull($auto->change_method);

        // Cash: 250 + 30 + 60 cost, plus the 20 that came back by UPI; UPI gets that 20
        $after = $this->register($user, $date);
        $this->assertEqualsWithDelta($before['Cash']['closing'] - 360, $after['Cash']['closing'], 0.001);
        $this->assertEqualsWithDelta($before['UPI']['closing'] + 20, $after['UPI']['closing'], 0.001);
    }

    public function test_fields_of_another_row_type_are_never_saved(): void
    {
        $user = User::factory()->create();
        $family = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
        $date = now()->toDateString();

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'income', 'source' => 'Gift', 'date' => $date, 'description' => 'Gift', 'amount' => '500', 'payment_method' => 'Cash',
                'is_unlogged' => '1', 'change_received' => '50', 'done_by' => 'Dad', 'add_to_main' => '1'],
            ['type' => 'personal', 'date' => $date, 'description' => 'Book', 'category_id' => $family->id, 'amount' => '90', 'payment_method' => 'Cash',
                'add_to_main' => '0', 'change_received' => '10', 'change_method' => 'UPI', 'tally_mode' => 'nonsense', 'is_unlogged' => '1'],
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash',
                'tally_mode' => 'nonsense', 'keep_separate' => '1', 'source' => 'Salary', 'done_to' => 'Mom', 'add_to_main' => '1'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success');

        $income = Income::query()->sole();
        $this->assertSame('Gift', $income->source);
        $this->assertSame('separate', $income->tally_mode);
        $this->assertFalse((bool) $income->keep_separate);

        $book = PersonalExpense::query()->sole();
        $this->assertNull($book->expense_id);
        $this->assertNull($book->change_received);

        $tea = Expense::query()->sole();
        $this->assertSame('Tea', $tea->description);
        $this->assertNull($tea->change_received);
        $this->assertFalse((bool) $tea->is_unlogged);
    }

    public function test_a_problem_row_saves_nothing(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        // A description with no amount is a problem, not an empty row
        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash'],
            ['type' => 'income', 'date' => $date, 'description' => 'Forgot the amount', 'amount' => '', 'payment_method' => 'UPI'],
        ]])->assertSessionHasErrors('rows.1.amount');

        // Split is not a method a single sheet row can use
        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Split'],
        ]])->assertSessionHasErrors('rows.0.payment_method');

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $date, 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash', 'change_received' => '-5'],
        ]])->assertSessionHasErrors('rows.0.change_received');

        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(0, Income::query()->count());
    }

    public function test_a_rejected_save_returns_the_rows_with_the_problem_row_marked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('bulk-entry.create'))->followingRedirects()->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => now()->toDateString(), 'description' => 'Tea', 'amount' => '20', 'payment_method' => 'Cash'],
            ['type' => 'income', 'source' => 'Gift', 'date' => now()->toDateString(), 'description' => 'Forgot the amount', 'amount' => '', 'payment_method' => 'UPI', 'tally_mode' => 'tally_future'],
        ]])
            ->assertOk()
            ->assertSee('Nothing was saved')
            ->assertSee('data-server-error="The amount field is required."', false)
            ->assertSee('value="Forgot the amount"', false)
            ->assertSee('<option value="tally_future" selected>Tally for future</option>', false);

        $this->assertSame(0, Expense::query()->count());
    }

    public function test_a_bulk_save_on_a_later_day_leaves_earlier_closings_unchanged(): void
    {
        $user = User::factory()->create();
        $earlier = now()->subDays(3)->toDateString();
        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'income', 'source' => 'Gift', 'date' => $earlier, 'amount' => '1000', 'payment_method' => 'Cash', 'tally_mode' => 'separate'],
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => $earlier, 'description' => 'Lunch', 'amount' => '120', 'payment_method' => 'Cash'],
        ]])->assertSessionHasNoErrors();
        $closingBefore = $this->register($user, $earlier)['Cash']['closing'];

        $this->actingAs($user)->post(route('bulk-entry.store'), ['rows' => [
            ['type' => 'expense', 'category_id' => $this->anyExpenseCategoryId(), 'date' => now()->toDateString(), 'description' => 'Bus', 'amount' => '40', 'payment_method' => 'Cash', 'change_received' => '10', 'change_method' => 'UPI'],
            ['type' => 'income', 'source' => 'Gift', 'date' => now()->toDateString(), 'amount' => '300', 'payment_method' => 'UPI', 'tally_mode' => 'tally_current', 'keep_separate' => '1'],
        ]])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($closingBefore, $this->register($user, $earlier)['Cash']['closing'], 0.001);
        $this->assertEqualsWithDelta(880.0, $closingBefore, 0.001);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function register(User $user, string $date): array
    {
        return app(DailyRegisterService::class)->getRegisterForDate($user, $date)['categories'];
    }
}
