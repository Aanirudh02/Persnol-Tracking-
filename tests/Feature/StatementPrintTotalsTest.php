<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseStatement;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatementPrintTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_statement_prints_page_month_and_statement_totals_once_each(): void
    {
        $user = User::factory()->create();
        $ids = [];
        foreach (range(1, 30) as $day) {
            $ids[] = Expense::create(['user_id' => $user->id, 'amount' => 10, 'date' => sprintf('2026-11-%02d', $day), 'description' => "Nov item {$day}", 'payment_method' => 'Cash'])->id;
        }
        $ids[] = Expense::create(['user_id' => $user->id, 'amount' => 100, 'date' => '2026-12-02', 'description' => 'Dec item', 'payment_method' => 'UPI'])->id;
        $statement = ExpenseStatement::create([
            'user_id' => $user->id,
            'title' => 'Nov to Dec',
            'type' => 'normal',
            'period_type' => 'custom',
            'start_date' => '2026-11-01',
            'end_date' => '2026-12-06',
            'custom_expense_ids' => $ids,
            'total_amount' => 400,
        ]);

        $html = $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSeeInOrder([
                'December 2026 (till 06 Dec)', 'page 1 of 3', 'Page &amp; month total · December 2026 (till 06 Dec) (1 item)', '₹100.00',
                'November 2026', 'page 2 of 3', 'Page 2 total (23 items)', '₹230.00',
                'November 2026', 'page 3 of 3', 'Page 3 total (7 items)', '₹70.00',
                'Month total · November 2026 (30 items)', '₹300.00',
                'Statement total (31 items)', '₹400.00',
                'Month-wise totals', 'December 2026 (till 06 Dec)', 'November 2026', 'Statement total', '₹400.00',
            ], false)
            ->getContent();

        $this->assertStringNotContainsString('<tfoot', $html, 'a table footer repeats the total on every printed page');
        $this->assertStringNotContainsString('items changed since', $html);
        $this->assertStringContainsString('id="toast-container" class="fixed bottom-20 md:bottom-5 right-5 z-50 flex flex-col gap-2 pointer-events-none print:hidden"', $html, 'the "Statement created" message must not be printed over the rows');
    }

    public function test_personal_statement_uses_the_same_print_totals(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Hotel Food', 'color' => '#ec4899']);
        $lunch = PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 519, 'date' => '2026-12-06', 'description' => 'Lunch in arya bhavan', 'done_by' => 'Father']);
        $statement = ExpenseStatement::create([
            'user_id' => $user->id,
            'title' => 'Personal Dec',
            'type' => 'personal',
            'period_type' => 'custom',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'custom_expense_ids' => [$lunch->id],
            'total_amount' => 500,
        ]);

        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Page &amp; month total · December 2026 (1 item)', false)
            ->assertSee('Lunch in arya bhavan')
            ->assertSee('Statement total (1 item)')
            ->assertSee('Value saved when the statement was taken: ₹500.00')
            ->assertDontSee('Month-wise totals');
    }

    public function test_rows_with_long_notes_start_a_new_page_sooner(): void
    {
        $user = User::factory()->create();
        $ids = [];
        foreach (range(1, 12) as $day) {
            $ids[] = Expense::create(['user_id' => $user->id, 'amount' => 10, 'date' => sprintf('2026-10-%02d', $day), 'description' => "Long {$day}", 'payment_method' => 'Cash', 'notes' => str_repeat('A long note that wraps over several printed lines. ', 6)])->id;
        }
        $statement = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'Oct', 'type' => 'normal', 'period_type' => 'custom', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'custom_expense_ids' => $ids, 'total_amount' => 120]);

        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('page 1 of 3')
            ->assertSee('Page 1 total (3 items)')
            ->assertSee('Page 2 total (7 items)')
            ->assertSee('Month total · October 2026 (12 items)', false);
    }

    public function test_closed_expenses_are_listed_but_not_counted_like_the_expenses_page(): void
    {
        $user = User::factory()->create();
        $open = Expense::create(['user_id' => $user->id, 'amount' => 2760, 'date' => '2026-11-10', 'description' => 'Open spend', 'payment_method' => 'UPI']);
        $closed = Expense::create(['user_id' => $user->id, 'amount' => 260, 'date' => '2026-11-11', 'description' => 'Settled spend', 'payment_method' => 'Cash', 'is_closed' => true]);

        $this->actingAs($user)->post(route('statements.store'), ['type' => 'normal', 'period_type' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'])->assertRedirect();
        $statement = ExpenseStatement::query()->firstOrFail();
        $this->assertEqualsWithDelta(2760, (float) $statement->total_amount, 0.001);
        $this->assertEqualsCanonicalizing([$open->id, $closed->id], $statement->custom_expense_ids);

        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Settled spend')
            ->assertSee('Settled · not counted')
            ->assertSeeInOrder(['Page &amp; month total · November 2026 (1 item)', '₹2,760.00', 'Settled/archived, not counted: 1 item', '₹260.00', 'Statement total (1 item)', '₹2,760.00', 'Total including settled/archived', '₹3,020.00'], false)
            ->assertDontSee('items changed since');
    }

    public function test_personal_statement_leaves_out_settled_and_archived_items_like_the_personal_expenses_page(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Shopping', 'color' => '#ec4899']);
        PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 300, 'date' => '2026-11-05', 'description' => 'Open shirt']);
        PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 200, 'date' => '2026-11-06', 'description' => 'Closed shoes', 'is_closed' => true]);
        PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 50, 'date' => '2026-11-07', 'description' => 'Old archived', 'is_archived' => true]);

        $pageTotal = $this->actingAs($user)->get(route('personal-expenses.index', ['period' => 'custom', 'from_date' => '2026-11-01', 'to_date' => '2026-11-30']))
            ->assertOk()->viewData('totalAmount');

        $this->actingAs($user)->post(route('statements.store'), ['type' => 'personal', 'period_type' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'])->assertRedirect();
        $statement = ExpenseStatement::query()->firstOrFail();

        $this->assertEqualsWithDelta(300, $pageTotal, 0.001);
        $this->assertEqualsWithDelta($pageTotal, (float) $statement->total_amount, 0.001);
        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Archived · not counted')
            ->assertSee('Settled · not counted')
            ->assertSeeInOrder(['Statement total (1 item)', '₹300.00'], false);
    }

    public function test_expense_statement_total_matches_the_expenses_page_total(): void
    {
        $user = User::factory()->create();
        Expense::create(['user_id' => $user->id, 'amount' => 1000, 'gst_amount' => 18, 'date' => '2026-11-03', 'description' => 'With GST', 'payment_method' => 'UPI']);
        Expense::create(['user_id' => $user->id, 'amount' => 500, 'date' => '2026-11-04', 'description' => 'Plain', 'payment_method' => 'Cash']);
        Expense::create(['user_id' => $user->id, 'amount' => 260, 'date' => '2026-11-05', 'description' => 'Closed one', 'payment_method' => 'Cash', 'is_closed' => true]);
        Expense::create(['user_id' => $user->id, 'amount' => 70, 'date' => '2026-11-06', 'description' => 'Archived one', 'payment_method' => 'Cash', 'is_archived' => true]);

        $pageTotal = $this->actingAs($user)->get(route('expenses.index', ['from_date' => '2026-11-01', 'to_date' => '2026-11-30']))
            ->assertOk()->viewData('totalAmount');

        $this->actingAs($user)->post(route('statements.store'), ['type' => 'normal', 'period_type' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'])->assertRedirect();
        $statement = ExpenseStatement::query()->firstOrFail();

        $this->assertEqualsWithDelta(1518, $pageTotal, 0.001);
        $this->assertEqualsWithDelta($pageTotal, (float) $statement->total_amount, 0.001);
        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Archived · not counted')
            ->assertSee('Settled · not counted')
            ->assertSeeInOrder(['Statement total (2 items)', '₹1,518.00', 'Total including settled/archived', '₹1,848.00'], false);
    }

    public function test_items_can_be_left_out_of_a_saved_statement_and_put_back(): void
    {
        $user = User::factory()->create();
        $keep = Expense::create(['user_id' => $user->id, 'amount' => 100, 'date' => '2026-11-10', 'description' => 'Keep me', 'payment_method' => 'UPI']);
        $drop = Expense::create(['user_id' => $user->id, 'amount' => 10008.57, 'date' => '2026-11-11', 'description' => 'Sent to dad', 'payment_method' => 'UPI']);
        $statement = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'Nov', 'type' => 'normal', 'period_type' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'custom_expense_ids' => [$keep->id, $drop->id], 'total_amount' => 10108.57]);

        $this->actingAs($user)->patch(route('statements.update-items', $statement), ['leave_out' => [$drop->id]])->assertRedirect();
        $statement->refresh();
        $this->assertSame([$keep->id], $statement->custom_expense_ids);
        $this->assertSame([$drop->id], $statement->excluded_expense_ids);
        $this->assertEqualsWithDelta(100, (float) $statement->total_amount, 0.001);
        $this->assertNotNull(Expense::find($drop->id), 'leaving an item out must not delete the expense');

        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSeeInOrder(['Statement total (1 item)', '₹100.00', 'Left out of this statement (1', 'Sent to dad'], false);

        $this->actingAs($user)->patch(route('statements.update-items', $statement), ['put_back' => [$drop->id]])->assertRedirect();
        $statement->refresh();
        $this->assertEqualsCanonicalizing([$keep->id, $drop->id], $statement->custom_expense_ids);
        $this->assertNull($statement->excluded_expense_ids);
        $this->assertEqualsWithDelta(10108.57, (float) $statement->total_amount, 0.001);
    }

    public function test_another_user_cannot_change_statement_items(): void
    {
        $owner = User::factory()->create();
        $expense = Expense::create(['user_id' => $owner->id, 'amount' => 50, 'date' => '2026-11-10', 'description' => 'Mine', 'payment_method' => 'UPI']);
        $statement = ExpenseStatement::create(['user_id' => $owner->id, 'title' => 'Nov', 'type' => 'normal', 'period_type' => 'custom', 'custom_expense_ids' => [$expense->id], 'total_amount' => 50]);

        $this->actingAs(User::factory()->create())->patch(route('statements.update-items', $statement), ['leave_out' => [$expense->id]])->assertForbidden();
        $this->assertSame([$expense->id], $statement->fresh()->custom_expense_ids);
    }

    public function test_saved_totals_are_recounted_without_closed_items_and_the_fix_can_be_undone(): void
    {
        $user = User::factory()->create();
        $open = Expense::create(['user_id' => $user->id, 'amount' => 2760, 'date' => '2026-11-10', 'description' => 'Open', 'payment_method' => 'UPI']);
        $closed = Expense::create(['user_id' => $user->id, 'amount' => 260, 'date' => '2026-11-11', 'description' => 'Closed', 'payment_method' => 'Cash', 'is_closed' => true]);
        $old = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'Old', 'type' => 'normal', 'period_type' => 'custom', 'custom_expense_ids' => [$open->id, $closed->id], 'total_amount' => 3020]);
        $alreadyRight = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'Right', 'type' => 'normal', 'period_type' => 'custom', 'custom_expense_ids' => [$open->id], 'total_amount' => 2760]);
        $expenseRowsBefore = Expense::query()->orderBy('id')->get(['id', 'amount', 'is_closed'])->toArray();

        $fix = require database_path('migrations/2026_12_06_144921_recount_statement_totals_without_closed_items.php');
        $fix->up();

        $this->assertEqualsWithDelta(2760, (float) $old->fresh()->total_amount, 0.001);
        $this->assertEqualsWithDelta(2760, (float) $alreadyRight->fresh()->total_amount, 0.001);
        $this->assertSame(1, AuditLog::query()->where('module', 'expense_statement')->where('action', 'data_fix')->count());
        $this->assertSame($expenseRowsBefore, Expense::query()->orderBy('id')->get(['id', 'amount', 'is_closed'])->toArray(), 'expenses must not change');

        $fix->down();

        $this->assertEqualsWithDelta(3020, (float) $old->fresh()->total_amount, 0.001);
        $this->assertSame(0, AuditLog::query()->where('module', 'expense_statement')->count());
    }

    public function test_personal_statement_has_the_same_print_pages_and_leave_out(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family', 'color' => '#ec4899']);
        $ids = [];
        foreach (range(1, 14) as $day) {
            $ids[] = PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 10, 'date' => sprintf('2026-11-%02d', $day), 'description' => "Item {$day}", 'done_by' => 'Father', 'done_to' => 'Mother'])->id;
        }
        $statement = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'Personal Nov', 'type' => 'personal', 'period_type' => 'custom', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'custom_expense_ids' => $ids, 'total_amount' => 140]);

        $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Page 1 total (7 items)')
            ->assertSee('Page 2 total (7 items)')
            ->assertSee('Month total · November 2026 (14 items)', false)
            ->assertSee('Edit items')
            ->assertSee('100%');

        $this->actingAs($user)->patch(route('statements.update-items', $statement), ['leave_out' => [$ids[0]]])->assertRedirect();
        $this->assertEqualsWithDelta(130, (float) $statement->fresh()->total_amount, 0.001);
        $this->assertSame([$ids[0]], $statement->fresh()->excluded_expense_ids);
    }

    public function test_the_list_shows_the_same_total_as_the_statement(): void
    {
        $user = User::factory()->create();
        $expense = fn (float $amount, array $more = []): Expense => Expense::create(['user_id' => $user->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => '2026-12-06', 'description' => 'Item', 'payment_method' => 'Cash', 'is_voluntary' => false, ...$more]);
        $changed = $expense(100, ['gst_amount' => 5]);
        $ids = [$changed->id, $expense(40)->id, $expense(30, ['is_closed' => true])->id];
        $expense(7);
        $byList = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'By list', 'type' => 'normal', 'period_type' => 'custom', 'custom_expense_ids' => $ids, 'total_amount' => 145]);
        $byDates = ExpenseStatement::create(['user_id' => $user->id, 'title' => 'By dates', 'type' => 'normal', 'period_type' => 'custom', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'total_amount' => 152]);
        MoneyBack::create(['user_id' => $user->id, 'expense_id' => $changed->id, 'kind' => MoneyBack::KIND_REFUND, 'amount' => 15, 'date' => '2026-12-07', 'payment_method' => 'Cash']);
        $changed->update(['amount' => 120]);

        $totals = $this->actingAs($user)->get(route('statements.index'))->assertOk()->assertSee('₹150.00')->assertSee('₹157.00')->assertDontSee('₹145.00')->viewData('statementTotals');
        foreach ([$byList, $byDates] as $statement) {
            $this->assertSame($this->get(route('statements.show', $statement))->viewData('itemsTotal'), $totals[$statement->id]);
        }
        $this->assertSame([150.0, 157.0], [$totals[$byList->id], $totals[$byDates->id]]);
    }
}
