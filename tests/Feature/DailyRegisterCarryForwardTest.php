<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DailyBalance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\MoneyBack;
use App\Models\PaymentWallet;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyRegisterService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyRegisterCarryForwardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function registerUser(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->firstOrCreate(['name' => 'Admin']));

        return $user;
    }

    private function incomeFor(User $user, float $amount, string $date, string $method = 'UPI'): Income
    {
        return Income::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'source' => 'Salary',
            'date' => $date,
            'payment_method' => $method,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function upiOn(User $user, string $date): array
    {
        return app(DailyRegisterService::class)->getRegisterForDate($user, $date)['categories']['UPI'];
    }

    public function test_a_month_opens_with_the_previous_days_closing_not_an_older_saved_snapshot(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-11-10',
            'categories_data' => ['UPI' => ['opening' => 625, 'adjustment' => 0, 'closing' => 625]],
        ]);
        $this->incomeFor($user, 625, '2026-11-10');
        $this->incomeFor($user, 300, '2026-11-20');

        $this->assertEquals(925.0, $this->upiOn($user, '2026-11-30')['closing']);
        $this->assertEquals(925.0, $this->upiOn($user, '2026-12-01')['opening']);
    }

    public function test_months_before_december_2026_still_open_at_the_last_saved_day(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-10-15',
            'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 0, 'closing' => 5000]],
        ]);
        $this->incomeFor($user, 200, '2026-11-05');

        $this->assertEquals(5000.0, $this->upiOn($user, '2026-11-01')['opening']);
        $this->assertEquals(5200.0, $this->upiOn($user, '2026-11-30')['closing']);
        $this->assertEquals(5200.0, $this->upiOn($user, '2026-12-01')['opening']);
    }

    public function test_editing_a_days_opening_sticks_and_carries_forward(): void
    {
        $user = $this->registerUser();
        $this->incomeFor($user, 625, '2026-11-30');
        $this->assertEquals(625.0, $this->upiOn($user, '2026-12-01')['opening']);

        $this->actingAs($user)->post(route('daily-balances.update'), [
            'record_date' => '2026-12-01',
            'categories' => ['UPI' => ['opening' => '925', 'adjustment' => '0', 'closing' => '925']],
        ])->assertRedirect()->assertSessionHas('success');

        $dayOne = $this->upiOn($user, '2026-12-01');
        $this->assertTrue($dayOne['is_opening_manual']);
        $this->assertEquals(925.0, $dayOne['opening']);
        $this->assertEquals(925.0, $this->upiOn($user, '2026-12-04')['opening']);

        // Saving the computed value again makes the opening automatic once more
        $this->actingAs($user)->post(route('daily-balances.update'), [
            'record_date' => '2026-12-01',
            'categories' => ['UPI' => ['opening' => '625', 'adjustment' => '0', 'closing' => '625']],
        ]);

        $this->assertFalse($this->upiOn($user, '2026-12-01')['is_opening_manual']);
        $this->assertSame(1, DailyBalance::where('user_id', $user->id)->count());
    }

    public function test_an_adjustment_alone_keeps_the_opening_automatic(): void
    {
        $user = $this->registerUser();
        $this->incomeFor($user, 500, '2026-11-30');

        $this->actingAs($user)->post(route('daily-balances.update'), [
            'record_date' => '2026-12-02',
            'categories' => ['UPI' => ['opening' => '500', 'adjustment' => '-20', 'closing' => '480', 'adjustment_note' => 'Bank fee']],
        ]);

        $dayTwo = $this->upiOn($user, '2026-12-02');
        $this->assertFalse($dayTwo['is_opening_manual']);
        $this->assertEquals(480.0, $dayTwo['closing']);
        $this->assertEquals(480.0, $this->upiOn($user, '2026-12-03')['opening']);
    }

    public function test_statement_shows_page_month_and_grand_totals_once_each(): void
    {
        $user = $this->registerUser();
        $this->incomeFor($user, 1000, '2026-10-02');
        $this->incomeFor($user, 500, '2026-10-31');
        $this->incomeFor($user, 300, '2026-12-02');
        Expense::create(['user_id' => $user->id, 'amount' => 100, 'date' => '2026-12-03', 'description' => 'Recharge', 'payment_method' => 'UPI']);

        $html = $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-10-01', 'to' => '2026-12-06', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSeeInOrder([
                'UPI · October 2026', 'page 1 of 4', 'Page 1 total', '₹1,000.00',
                'UPI · October 2026', 'page 2 of 4', 'Page 2 total', '₹500.00',
                'Month total · October 2026', '₹1,500.00',
                'UPI · November 2026', 'page 3 of 4', 'Page &amp; month total · November 2026',
                'UPI · December 2026 (till 04 Dec)', 'page 4 of 4',
                'Page &amp; month total · December 2026 (till 04 Dec)', '₹300.00', '₹100.00',
                'Grand total · 01 Oct 2026 – 04 Dec 2026', '₹1,800.00', '₹100.00', '₹200.00',
                'UPI — month-wise totals', 'October 2026', 'November 2026', 'December 2026 (till 04 Dec)',
                'Income · October 2026', 'Page &amp; month total · October 2026 (2)', '₹1,500.00',
                'Income · December 2026 (till 04 Dec)', 'Page &amp; month total · December 2026 (till 04 Dec) (1)', '₹300.00',
                'Income total · 01 Oct 2026 – 04 Dec 2026 (3)', '₹1,800.00',
                'Income — month-wise totals',
                '✓ Income total ₹1,800.00 matches the register above.',
                'Expense total · 01 Oct 2026 – 04 Dec 2026 (1)', '₹100.00',
                '✓ Expense total ₹100.00 matches the register above.',
            ], false)
            ->getContent();

        $this->assertStringNotContainsString('<tfoot>', $html, 'a table footer repeats the full total on every printed page');
        $this->assertSame(2, substr_count($html, 'Grand total ·') + substr_count($html, '<td>Total · '));
    }

    public function test_statement_month_ending_on_its_last_day_is_not_marked_till_now(): void
    {
        $user = $this->registerUser();
        $this->incomeFor($user, 200, '2026-11-10');

        $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-11-01', 'to' => '2026-11-30', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSee('Page &amp; month total · November 2026', false)
            ->assertDontSee('(till 30 Nov)');
    }

    public function test_statement_lists_add_up_to_the_register_including_closed_and_split_payments(): void
    {
        $user = $this->registerUser();
        $this->incomeFor($user, 2000, '2026-11-02');
        Expense::create(['user_id' => $user->id, 'amount' => 300, 'date' => '2026-11-03', 'description' => 'Closed but paid', 'payment_method' => 'UPI', 'is_closed' => true]);
        Expense::create(['user_id' => $user->id, 'amount' => 450, 'date' => '2026-11-04', 'description' => 'Groceries', 'payment_method' => 'UPI']);
        Expense::create(['user_id' => $user->id, 'amount' => 99, 'date' => '2026-11-05', 'description' => 'Old unlogged', 'payment_method' => 'UPI', 'is_unlogged' => true]);
        Expense::create(['user_id' => $user->id, 'amount' => 70, 'date' => '2026-11-06', 'description' => 'Archived', 'payment_method' => 'UPI', 'is_archived' => true]);

        $response = $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-11-01', 'to' => '2026-11-30', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSee('✓ Income total ₹2,000.00 matches the register above.', false)
            ->assertSee('✓ Expense total ₹750.00 matches the register above.', false)
            ->assertSee('Closed but paid')
            ->assertDontSee('Old unlogged')
            ->assertDontSee('differs from the register');

        $this->assertEqualsWithDelta(750, $response->viewData('registerExpense'), 0.001);
        $this->assertEqualsWithDelta(750, $response->viewData('expenseList')['total'], 0.001);
    }

    public function test_an_expense_in_an_archived_category_is_left_out_of_the_register_like_the_wallet(): void
    {
        $user = $this->registerUser();
        $archived = ExpenseCategory::create(['name' => 'Old', 'user_id' => $user->id, 'is_archived' => true]);
        $this->incomeFor($user, 1000, '2026-11-02');
        Expense::create(['user_id' => $user->id, 'amount' => 200, 'date' => '2026-11-03', 'description' => 'Groceries', 'payment_method' => 'UPI']);
        Expense::create(['user_id' => $user->id, 'amount' => 80, 'date' => '2026-11-04', 'description' => 'In archived category', 'payment_method' => 'UPI', 'category_id' => $archived->id]);

        $this->assertEquals(800.0, $this->upiOn($user, '2026-11-30')['closing']);

        $response = $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-11-01', 'to' => '2026-11-30', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSee('✓ Expense total ₹200.00 matches the register above.', false)
            ->assertDontSee('In archived category');

        $this->assertEqualsWithDelta(200, $response->viewData('expenseList')['total'], 0.001);
    }

    public function test_income_of_an_archived_category_is_left_out_of_the_register_like_the_wallet(): void
    {
        $user = $this->registerUser();
        $archived = IncomeCategory::create(['name' => 'Old', 'user_id' => $user->id]);
        $this->incomeFor($user, 1000, '2026-11-02');
        $old = $this->incomeFor($user, 300, '2026-11-20');
        $old->update(['category_id' => $archived->id, 'source' => 'In archived category']);
        MoneyBack::create(['user_id' => $user->id, 'kind' => MoneyBack::KIND_GIVEN_BACK, 'income_id' => $old->id, 'amount' => 50, 'payment_method' => 'UPI', 'date' => '2026-11-20', 'person' => 'Ravi']);
        $wallet = PaymentWallet::create(['user_id' => $user->id, 'payment_method' => 'UPI', 'opening_balance' => 0, 'opening_as_of' => '2026-11-01']);

        $this->assertEquals(1250.0, $this->upiOn($user, '2026-11-20')['closing']);

        $archived->update(['is_archived' => true]);

        $this->assertEquals(1000.0, $this->upiOn($user, '2026-11-20')['closing']);
        $this->assertEquals(1000.0, app(WalletService::class)->balanceFor($user->id, $wallet));

        $statement = $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-11-01', 'to' => '2026-11-30', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSee('✓ Income total ₹1,000.00 matches the register above.', false)
            ->assertDontSee('In archived category');
        $this->assertEqualsWithDelta(1000, $statement->viewData('incomeList')['total'], 0.001);

        $this->get(route('daily-balances.index', ['date' => '2026-11-20']))
            ->assertOk()
            ->assertViewHas('selectedDayIncomes', fn ($incomes): bool => $incomes->isEmpty());

        Carbon::setTestNow(Carbon::parse('2026-11-20 12:00'));
        $this->get(route('daily-balances.today'))
            ->assertOk()
            ->assertViewHas('categoriesBreakdown', fn (array $breakdown): bool => $breakdown['UPI']['inflow'] === 0.0 && $breakdown['UPI']['closing'] === 1000.0)
            ->assertDontSee('In archived category');

        // Restoring the category brings it back: nothing was written
        $archived->update(['is_archived' => false]);

        $this->assertEquals(1250.0, $this->upiOn($user, '2026-11-20')['closing']);
    }

    public function test_statement_days_with_long_adjustment_notes_take_more_room_on_the_page(): void
    {
        $user = $this->registerUser();
        foreach (range(1, 10) as $day) {
            DailyBalance::create([
                'user_id' => $user->id,
                'record_date' => sprintf('2026-11-%02d', $day),
                'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 1, 'adjustment_note' => str_repeat('Counted wallet and found a small difference. ', 3), 'closing' => 0]],
            ]);
        }

        $this->actingAs($user)
            ->get(route('daily-balances.statement', ['from' => '2026-11-01', 'to' => '2026-11-30', 'types' => ['UPI']]))
            ->assertOk()
            ->assertSee('page 2 of 2')
            ->assertSee('Month total · November 2026', false);
    }

    public function test_today_page_uses_the_carried_balance(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-11-10',
            'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 0, 'closing' => 625]],
        ]);
        $this->incomeFor($user, 625, '2026-11-10');
        $this->incomeFor($user, 300, '2026-11-20');

        $this->actingAs($user)->get(route('daily-balances.today'))
            ->assertOk()
            ->assertViewHas('categoriesBreakdown', fn (array $breakdown): bool => $breakdown['UPI']['opening'] === 925.0);
    }

    public function test_cleanup_removes_only_the_workaround_adjustment_on_the_first_of_the_month(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-11-10',
            'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 0, 'closing' => 625.82], 'Cash' => ['opening' => 0, 'adjustment' => 0, 'closing' => 0]],
        ]);
        $this->incomeFor($user, 625.82, '2026-11-10');
        $this->incomeFor($user, 300, '2026-11-20');
        Expense::create(['user_id' => $user->id, 'amount' => 650, 'gst_amount' => 0, 'date' => '2026-12-01', 'description' => 'Haircare', 'payment_method' => 'UPI', 'paid_by' => 'Me', 'paid_by_type' => 'me']);
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-12-01',
            'categories_data' => [
                'UPI' => ['opening' => 925.82, 'adjustment' => 300, 'closing' => 275.82, 'is_opening_manual' => false],
                'Cash' => ['opening' => 0, 'adjustment' => 50, 'closing' => 50, 'is_opening_manual' => false],
            ],
        ]);

        (require database_path('migrations/2026_12_04_111833_remove_month_start_opening_workaround_adjustments.php'))->up();

        $dayOne = $this->upiOn($user, '2026-12-01');
        $this->assertEquals(925.82, $dayOne['opening']);
        $this->assertEquals(0.0, $dayOne['adjustment']);
        $this->assertEquals(275.82, $dayOne['closing']);
        $this->assertEquals(50.0, app(DailyRegisterService::class)->getRegisterForDate($user, '2026-12-01')['categories']['Cash']['adjustment']);

        // The original was backed up, and rolling back puts it back exactly
        $this->assertSame(1, AuditLog::where('module', 'daily_balance')->where('action', 'data_fix')->count());
        (require database_path('migrations/2026_12_04_111833_remove_month_start_opening_workaround_adjustments.php'))->down();

        $restored = DailyBalance::where('user_id', $user->id)->whereDate('record_date', '2026-12-01')->firstOrFail();
        $this->assertEquals(300, $restored->categories_data['UPI']['adjustment']);
        $this->assertEquals(50, $restored->categories_data['Cash']['adjustment']);
        $this->assertSame(0, AuditLog::where('action', 'data_fix')->count());
    }

    public function test_cleanup_leaves_a_day_alone_when_the_adjustment_was_already_removed(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-11-10',
            'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 0, 'closing' => 625.82]],
        ]);
        $this->incomeFor($user, 625.82, '2026-11-10');
        $this->incomeFor($user, 300, '2026-11-20');
        $dayOneData = ['UPI' => ['opening' => 925.82, 'adjustment' => 0, 'adjustment_note' => null, 'closing' => 925.82, 'is_opening_manual' => false, 'is_closing_manual' => false]];
        $dayOne = DailyBalance::create(['user_id' => $user->id, 'record_date' => '2026-12-01', 'categories_data' => $dayOneData]);

        (require database_path('migrations/2026_12_04_111833_remove_month_start_opening_workaround_adjustments.php'))->up();

        $this->assertEquals($dayOneData, $dayOne->fresh()->categories_data);
        $this->assertSame(0, AuditLog::where('action', 'data_fix')->count());
        $this->assertEquals(925.82, $this->upiOn($user, '2026-12-01')['opening']);
    }

    public function test_rerun_cleanup_removes_the_double_counted_adjustment_and_can_be_undone(): void
    {
        $user = $this->registerUser();
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-11-10',
            'categories_data' => ['UPI' => ['opening' => 0, 'adjustment' => 0, 'closing' => 625.82]],
        ]);
        $this->incomeFor($user, 625.82, '2026-11-10');
        $this->incomeFor($user, 300, '2026-11-20');
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-12-01',
            'categories_data' => ['UPI' => ['opening' => 625.82, 'adjustment' => 300, 'closing' => 925.82, 'is_opening_manual' => false]],
        ]);
        $migration = require database_path('migrations/2026_12_04_114048_rerun_month_start_workaround_cleanup.php');

        $migration->up();
        $this->assertEquals(0.0, $this->upiOn($user, '2026-12-01')['adjustment']);
        $this->assertEquals(925.82, $this->upiOn($user, '2026-12-01')['closing']);

        $migration->down();
        $this->assertEquals(300.0, $this->upiOn($user, '2026-12-01')['adjustment']);
    }
}
