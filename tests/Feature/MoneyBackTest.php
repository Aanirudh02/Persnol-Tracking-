<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpenseStatement;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\MoneyBack;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyRegisterService;
use App\Services\GPayAuditorService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyBackTest extends TestCase
{
    use RefreshDatabase;

    private const FIX_47 = '2026_12_11_073606_fix_change_income_47_into_purchase_change.php';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-11 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->create(['name' => 'Admin', 'display_name' => 'Admin']));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function expense(User $user, float $amount, string $method = 'Cash', string $date = '2026-12-07', array $extra = []): Expense
    {
        return Expense::query()->forceCreate([
            'user_id' => $user->id,
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $date,
            'time' => '10:00',
            'description' => 'Note and pen for college',
            'payment_method' => $method,
            'paid_by' => 'Me',
            'paid_by_type' => 'me',
            ...$extra,
        ]);
    }

    private function income(User $user, float $amount, string $method = 'Cash', string $date = '2026-12-07', string $source = 'Pocket money'): Income
    {
        return Income::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'source' => $source,
            'date' => $date,
            'time' => '09:00',
            'payment_method' => $method,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function day(User $user, string $date, string $method = 'Cash'): array
    {
        return app(DailyRegisterService::class)->getRegisterForDate($user, $date)['categories'][$method];
    }

    public function test_days_without_change_or_money_back_give_exactly_the_same_register(): void
    {
        $user = $this->user();
        $this->income($user, 1000, 'Cash', '2026-12-02');
        $this->expense($user, 120, 'Cash', '2026-12-03');
        $this->expense($user, 45, 'UPI', '2026-12-03');

        $cash = $this->day($user, '2026-12-03');
        $this->assertEquals(1000.0, $cash['opening']);
        $this->assertEquals(0.0, $cash['inflow']);
        $this->assertEquals(120.0, $cash['outflow']);
        $this->assertEquals(880.0, $cash['closing']);
        $this->assertEquals(0.0, $cash['money_back_in']);
        $this->assertEquals(0.0, $cash['money_back_out']);
        $this->assertEquals(-45.0, $this->day($user, '2026-12-03', 'UPI')['closing']);

        // A refund on a later day leaves earlier days exactly as they were
        $expense = Expense::query()->where('payment_method', 'Cash')->firstOrFail();
        MoneyBack::factory()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'amount' => 20, 'date' => '2026-12-05']);

        $this->assertEquals(880.0, $this->day($user, '2026-12-03')['closing']);
        $this->assertEquals(900.0, $this->day($user, '2026-12-05')['closing']);
    }

    public function test_change_back_the_same_way_lowers_what_left_that_method(): void
    {
        $user = $this->user();
        $this->expense($user, 250, 'Cash', '2026-12-07', ['change_received' => 50]);

        $cash = $this->day($user, '2026-12-07');
        $this->assertEquals(250.0, $cash['outflow']);
        $this->assertEquals(0.0, $cash['inflow']);
        $this->assertEquals(-250.0, $cash['closing']);
        $this->assertSame(300.0, $cash['expense_items'][0]['gave']);
        $this->assertStringContainsString('gave ₹300.00, change ₹50.00', $cash['expense_items'][0]['description']);
    }

    public function test_change_back_by_another_method_is_money_out_and_in(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 270, 'Cash', '2026-12-07', ['change_received' => 30, 'change_method' => 'UPI']);

        $cash = $this->day($user, '2026-12-07');
        $upi = $this->day($user, '2026-12-07', 'UPI');
        $this->assertEquals(300.0, $cash['outflow']);
        $this->assertEquals(30.0, $cash['money_back_out']);
        $this->assertEquals(30.0, $upi['inflow']);
        $this->assertEquals(30.0, $upi['money_back_in']);
        $this->assertEquals(270.0, $expense->netAmount());
    }

    public function test_the_seventh_december_fix_keeps_the_register_and_can_be_undone(): void
    {
        $user = $this->user();
        $group = ExpenseGroup::query()->forceCreate(['id' => 16, 'user_id' => $user->id, 'name' => 'Note and pen for college(270)']);
        $upiLine = $this->expense($user, 30, 'UPI', '2026-12-07', ['id' => 184, 'expense_group_id' => $group->id]);
        $cashLine = $this->expense($user, 300, 'Cash', '2026-12-07', ['id' => 185, 'expense_group_id' => $group->id]);
        $change = $this->income($user, 50, 'Cash', '2026-12-07', 'Change');
        $change->forceFill(['id' => 47])->save();
        $otherExpense = $this->expense($user, 80, 'Cash', '2026-12-07');
        IncomeExpenseTally::create(['user_id' => $user->id, 'income_id' => 47, 'expense_id' => $otherExpense->id, 'allocated_amount' => 50]);

        $before = [$this->day($user, '2026-12-07')['closing'], $this->day($user, '2026-12-11')['carry_forward'], $this->day($user, '2026-12-07', 'UPI')['closing']];

        (require database_path('migrations/'.self::FIX_47))->up();

        $after = [$this->day($user, '2026-12-07')['closing'], $this->day($user, '2026-12-11')['carry_forward'], $this->day($user, '2026-12-07', 'UPI')['closing']];
        $this->assertEquals($before, $after);

        $cashLine->refresh();
        $this->assertEquals(250.0, (float) $cashLine->amount);
        $this->assertEquals(50.0, $cashLine->changeReceived());
        $this->assertSoftDeleted('incomes', ['id' => 47]);
        $this->assertDatabaseCount('income_expense_tallies', 0);
        $this->assertEquals(280.0, $group->expenses()->get()->sum(fn (Expense $line): float => $line->totalAmount()));
        $this->assertEquals(30.0, (float) $upiLine->fresh()->amount);
        $this->assertSame(1, AuditLog::query()->where('module', 'old_entry_fix')->where('action', 'data_fix')->count());

        // The group shows the cost and what was given
        $this->actingAs($user)->get(route('expenses.index'))->assertOk()->assertSee('Cash ₹250.00 (gave ₹300.00)');

        (require database_path('migrations/'.self::FIX_47))->down();

        $this->assertEquals(300.0, (float) $cashLine->fresh()->amount);
        $this->assertNull($cashLine->fresh()->change_received);
        $this->assertNotSoftDeleted('incomes', ['id' => 47]);
        $this->assertDatabaseHas('income_expense_tallies', ['income_id' => 47, 'expense_id' => $otherExpense->id]);
        $this->assertSame(0, AuditLog::query()->where('action', 'data_fix')->count());
    }

    public function test_the_seventh_december_fix_does_nothing_when_the_rows_differ(): void
    {
        $user = $this->user();
        $this->expense($user, 300, 'Cash', '2026-12-07', ['id' => 185]);
        $income = $this->income($user, 60, 'Cash', '2026-12-07', 'Change');
        $income->forceFill(['id' => 47])->save();

        (require database_path('migrations/'.self::FIX_47))->up();

        $this->assertEquals(300.0, (float) Expense::query()->findOrFail(185)->amount);
        $this->assertNotSoftDeleted('incomes', ['id' => 47]);
        $this->assertSame(0, AuditLog::query()->where('action', 'data_fix')->count());
    }

    public function test_grouped_expense_lines_take_change_and_store_the_real_cost(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 280,
            'description' => 'Note and pen for college',
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
            'add_group_expense' => '1',
            'group_expenses' => [
                ['amount' => 30, 'payment_method' => 'UPI'],
                ['amount' => 300, 'payment_method' => 'Cash', 'change' => 50],
            ],
        ])->assertRedirect(route('expenses.index'));

        $cashLine = Expense::query()->where('payment_method', 'Cash')->firstOrFail();
        $this->assertEquals(250.0, (float) $cashLine->amount);
        $this->assertEquals(50.0, $cashLine->changeReceived());
        $this->assertNull($cashLine->change_method);
        $this->assertNull(Expense::query()->where('payment_method', 'UPI')->firstOrFail()->change_received);
        $this->assertEquals(-250.0, $this->day($user, '2026-12-07')['closing']);
    }

    public function test_single_expense_keeps_the_change_box_and_edit_breakdown_puts_change_on_one_line(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 270,
            'description' => 'Notes',
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
            'change_received' => 30,
            'change_method' => 'UPI',
        ])->assertRedirect(route('expenses.index'));

        $expense = Expense::query()->firstOrFail();
        $this->assertEquals(30.0, $expense->changeReceived());
        $this->assertSame('UPI', $expense->change_method);

        $this->actingAs($user)->put(route('expenses.update', $expense), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 280,
            'description' => 'Notes',
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
            'reason' => 'Paid two ways',
            'add_group_expense' => '1',
            'group_expenses' => [
                ['amount' => 30, 'payment_method' => 'UPI'],
                ['amount' => 300, 'payment_method' => 'Cash', 'change' => 50],
            ],
        ])->assertRedirect(route('expenses.index'));

        $expense->refresh();
        $this->assertSame(['UPI' => 30.0, 'Cash' => 250.0], $expense->paymentBreakdownAmounts());
        $this->assertEquals(50.0, $expense->changeReceived());
        $this->assertSame('Cash', $expense->change_method);
        $this->assertEquals(-250.0, $this->day($user, '2026-12-07')['closing']);

        // The edit form shows what was given on the change line
        $this->actingAs($user)->get(route('expenses.edit', $expense))->assertOk()->assertSee('"change":50', false);

        $this->actingAs($user)->from(route('expenses.edit', $expense))->put(route('expenses.update', $expense), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 280,
            'description' => 'Notes',
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
            'reason' => 'Two lines with change',
            'add_group_expense' => '1',
            'group_expenses' => [
                ['amount' => 40, 'payment_method' => 'UPI', 'change' => 10],
                ['amount' => 300, 'payment_method' => 'Cash', 'change' => 50],
            ],
        ])->assertSessionHasErrors('group_expenses');
    }

    public function test_given_back_lowers_the_income_and_is_money_out_on_its_day(): void
    {
        $user = $this->user();
        $income = $this->income($user, 50, 'UPI', '2026-12-05', 'From dad for snacks');

        $this->actingAs($user)->post(route('money-back.income', $income), [
            'kind' => 'given_back',
            'amount' => 20,
            'payment_method' => 'UPI',
            'date' => '2026-12-06',
        ])->assertSessionHasNoErrors();

        $income->refresh();
        $this->assertEquals(30.0, $income->netAmount());
        $this->assertEquals(30.0, $income->untalliedAmount());
        $upi = $this->day($user, '2026-12-06', 'UPI');
        $this->assertEquals(20.0, $upi['outflow']);
        $this->assertEquals(30.0, $upi['closing']);

        // Never more than what is left, and an expense kind is refused on an income
        $this->actingAs($user)->post(route('money-back.income', $income), ['kind' => 'given_back', 'amount' => 31, 'payment_method' => 'UPI', 'date' => '2026-12-06'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('money-back.income', $income), ['kind' => 'refund', 'amount' => 5, 'payment_method' => 'UPI', 'date' => '2026-12-06'])
            ->assertSessionHasErrors('kind');

        $this->actingAs($user)->get(route('income.show', $income))->assertOk()->assertSeeText('Given back ₹20.00 · kept ₹30.00');
    }

    public function test_refund_and_paid_back_lower_the_net_cost_and_come_in_on_their_day(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 100, 'Cash', '2026-12-03');

        $this->actingAs($user)->post(route('money-back.expense', $expense), [
            'kind' => 'paid_back', 'amount' => 60, 'payment_method' => 'UPI', 'date' => '2026-12-09', 'person' => 'Sanjeev bro',
        ])->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertEquals(40.0, $expense->netAmount());
        $this->assertEquals(40.0, $expense->myShareAmount());
        $this->assertEquals(-100.0, $this->day($user, '2026-12-03')['closing']);
        $upi = $this->day($user, '2026-12-09', 'UPI');
        $this->assertEquals(60.0, $upi['inflow']);
        $this->assertStringContainsString('Paid back: Note and pen for college (Sanjeev bro)', $upi['income_items'][0]['source']);
        $this->assertSame(1, AuditLog::query()->where('module', 'money_back')->where('action', 'created')->count());

        $this->actingAs($user)->post(route('money-back.expense', $expense), ['kind' => 'refund', 'amount' => 41, 'payment_method' => 'Cash', 'date' => '2026-12-09'])
            ->assertSessionHasErrors('amount');

        // Removing it puts everything back
        $this->actingAs($user)->delete(route('money-back.destroy', MoneyBack::query()->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertEquals(100.0, $expense->fresh()->netAmount());
        $this->assertEquals(0.0, $this->day($user, '2026-12-09', 'UPI')['inflow']);
    }

    public function test_another_users_money_back_cannot_be_added_or_removed(): void
    {
        $owner = $this->user();
        $other = User::factory()->create();
        $expense = $this->expense($owner, 100);
        $moneyBack = MoneyBack::factory()->create(['user_id' => $owner->id, 'expense_id' => $expense->id, 'amount' => 10]);

        $this->actingAs($other)->post(route('money-back.expense', $expense), ['kind' => 'refund', 'amount' => 5, 'payment_method' => 'Cash', 'date' => '2026-12-09'])->assertForbidden();
        $this->actingAs($other)->delete(route('money-back.destroy', $moneyBack))->assertForbidden();
        $this->actingAs($other)->post(route('money-back.expect-expense', $expense), ['pay_back_expected_from' => 'Me'])->assertForbidden();
    }

    public function test_waiting_list_shows_what_is_still_due_until_it_is_paid_back(): void
    {
        $user = $this->user();
        $xerox = $this->expense($user, 100, 'Cash', '2026-12-03', ['description' => 'Xerox']);

        $this->actingAs($user)->post(route('money-back.expect-expense', $xerox), ['pay_back_expected_from' => 'Sanjeev bro'])->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('money-back.waiting'))
            ->assertOk()
            ->assertSeeText('Xerox')
            ->assertSeeText('still due ₹100.00');
        $this->actingAs($user)->get(route('credits.index'))->assertOk()->assertSeeText('waiting to be paid back');

        $this->actingAs($user)->post(route('money-back.expense', $xerox), ['kind' => 'paid_back', 'amount' => 40, 'payment_method' => 'Cash', 'date' => '2026-12-09']);
        $this->assertEquals(60.0, $xerox->fresh()->payBackStillDue());
        $this->assertSame('Sanjeev bro', MoneyBack::query()->firstOrFail()->person);

        $this->actingAs($user)->post(route('money-back.expense', $xerox), ['kind' => 'paid_back', 'amount' => 60, 'payment_method' => 'Cash', 'date' => '2026-12-10']);
        $this->assertEquals(0.0, $xerox->fresh()->payBackStillDue());
        $this->actingAs($user)->get(route('money-back.waiting'))
            ->assertOk()
            ->assertSeeText('Nothing is waiting to be paid back')
            ->assertSeeText('₹100.00 paid back');
    }

    public function test_personal_expense_money_back_reaches_the_register_only_when_linked_to_main(): void
    {
        $user = $this->user();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Medicines']);

        $this->actingAs($user)->post(route('personal-expenses.store'), [
            'category_id' => $category->id,
            'amount' => 360,
            'date' => '2026-12-05',
            'description' => 'Tablets for Father',
            'payment_method' => 'Cash',
            'change_received' => 40,
        ])->assertRedirect(route('personal-expenses.index'));
        $separate = PersonalExpense::query()->firstOrFail();
        $this->assertEquals(40.0, $separate->changeReceived());

        $this->actingAs($user)->post(route('money-back.personal', $separate), ['kind' => 'refund', 'amount' => 60, 'payment_method' => 'Cash', 'date' => '2026-12-06']);
        $this->assertEquals(300.0, $separate->fresh()->netAmount());
        $this->assertEquals(0.0, $this->day($user, '2026-12-06')['inflow']);

        // "+ Add to Main" later carries the refund over to the main expense and the register
        $linked = $separate->syncLinkedNormalExpense();
        $this->assertEquals(40.0, $linked->changeReceived());
        $this->assertEquals(300.0, $linked->fresh()->netAmount());
        $this->assertEquals(60.0, $this->day($user, '2026-12-06')['inflow']);

        $this->actingAs($user)->get(route('personal-expenses.index'))->assertOk()->assertSeeText('net ₹300.00');
        $this->actingAs($user)->get(route('personal-expenses.show', $separate))->assertOk()->assertSeeText('also in Main expenses');
    }

    public function test_statements_and_the_register_statement_count_money_back(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 100, 'Cash', '2026-12-03', ['description' => 'Xerox']);
        $this->income($user, 500, 'Cash', '2026-12-01');
        MoneyBack::factory()->paidBack()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'amount' => 60, 'date' => '2026-12-09']);

        $this->actingAs($user)->post(route('statements.store'), [
            'type' => 'normal',
            'period_type' => 'custom',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $statement = ExpenseStatement::query()->firstOrFail();
        $this->assertEquals(40.0, (float) $statement->total_amount);
        $this->actingAs($user)->get(route('statements.show', $statement))->assertOk()->assertSeeText('cost ₹100.00 − ₹60.00 back');

        $this->actingAs($user)->get(route('daily-balances.statement', ['from' => '2026-12-01', 'to' => '2026-12-10', 'types' => ['Cash']]))
            ->assertOk()
            ->assertSeeText('Money back & change')
            ->assertSeeText('Income total ₹500.00 matches the register above.')
            ->assertSeeText('Expense total ₹100.00 matches the register above.');
    }

    public function test_today_page_includes_money_back_in_the_day(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 100, 'Cash', '2026-12-03');
        MoneyBack::factory()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'kind' => 'refund', 'amount' => 25, 'payment_method' => 'Cash', 'date' => '2026-12-11']);

        $this->actingAs($user)->get(route('daily-balances.today'))
            ->assertOk()
            ->assertSeeText('↩ Refund: Note and pen for college')
            ->assertSeeText('+₹25.00');
        $this->assertEquals(-75.0, $this->day($user, '2026-12-11')['closing']);
    }

    public function test_wallet_balances_count_money_back_like_the_register(): void
    {
        $user = $this->user();
        $wallet = PaymentWallet::query()->create(['user_id' => $user->id, 'payment_method' => 'UPI', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        $income = $this->income($user, 200, 'UPI', '2026-12-02');
        $expense = $this->expense($user, 100, 'UPI', '2026-12-03');
        $this->expense($user, 270, 'Cash', '2026-12-04', ['change_received' => 30, 'change_method' => 'UPI']);
        MoneyBack::factory()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'amount' => 60, 'payment_method' => 'UPI', 'date' => '2026-12-05']);
        MoneyBack::factory()->givenBack()->create(['user_id' => $user->id, 'income_id' => $income->id, 'amount' => 20, 'payment_method' => 'UPI', 'date' => '2026-12-06']);

        // 1000 + 200 − 100 + 30 change + 60 paid back − 20 given back
        $this->assertEquals(1170.0, app(WalletService::class)->balanceFor($user->id, $wallet));
        $this->assertEquals(1170.0, $this->day($user, '2026-12-06', 'UPI')['closing']);
    }

    public function test_gpay_auditor_matches_money_back_instead_of_asking_for_income(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 250, 'UPI', '2026-12-03', ['description' => 'Shoes', 'change_received' => 50]);
        MoneyBack::factory()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'kind' => 'refund', 'amount' => 120, 'payment_method' => 'UPI', 'date' => '2026-12-09']);

        $result = app(GPayAuditorService::class)->audit($user, [
            ['merchant' => 'Shoe shop', 'date' => '2026-12-03', 'date_display' => '3 Dec', 'amount' => 300.0, 'type' => 'debit', 'raw' => ''],
            ['merchant' => 'Shoe shop', 'date' => '2026-12-09', 'date_display' => '9 Dec', 'amount' => 120.0, 'type' => 'credit', 'raw' => ''],
        ]);

        $this->assertSame([], $result['missing_incomes']);
        $this->assertSame([], $result['missing_expenses']);
        $this->assertSame(['expense', 'money_back_in'], array_column($result['matched'], 'type'));
    }

    public function test_an_edit_cannot_lower_the_amount_below_what_came_back(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 100, 'Cash', '2026-12-10');
        $income = $this->income($user, 50, 'Cash', '2026-12-10');
        MoneyBack::factory()->create(['user_id' => $user->id, 'expense_id' => $expense->id, 'amount' => 60, 'date' => '2026-12-10']);
        MoneyBack::factory()->givenBack()->create(['user_id' => $user->id, 'income_id' => $income->id, 'amount' => 20, 'date' => '2026-12-10']);

        $this->actingAs($user)->put(route('expenses.update', $expense), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 50, 'description' => 'Xerox', 'payment_method' => 'Cash', 'date' => '2026-12-10', 'reason' => 'Typo',
        ])->assertSessionHasErrors('amount');
        $this->assertEquals(100.0, (float) $expense->fresh()->amount);

        $this->actingAs($user)->put(route('income.update', $income), [
            'amount' => 10, 'source' => 'Pocket money', 'date' => '2026-12-10', 'payment_method' => 'Cash',
        ])->assertSessionHasErrors('amount');
        $this->assertEquals(50.0, (float) $income->fresh()->amount);

        $this->actingAs($user)->get(route('income.index'))
            ->assertOk()
            ->assertSeeText('₹30.00')
            ->assertSeeText('given back · kept ₹30.00');
    }

    public function test_detail_pages_show_the_money_back_panel(): void
    {
        $user = $this->user();
        $expense = $this->expense($user, 250, 'Cash', '2026-12-07', ['change_received' => 50]);

        $this->actingAs($user)->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertSeeText('Money back')
            ->assertSeeText('gave ₹300.00 · change ₹50.00');
        $this->actingAs($user)->get(route('daily-balances.index', ['date' => '2026-12-07']))->assertOk();
        $this->actingAs($user)->get(route('expenses.create'))->assertOk()->assertSeeText('Change received');
    }
}
