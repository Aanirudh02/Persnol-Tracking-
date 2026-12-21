<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\MoneyBack;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\SpendingLimitService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What counts in a total is the same on every page, and no expense counts twice.
 */
class SameTotalsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $food;

    private PersonalExpenseCategory $family;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->sync([Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator'])->id]);
        $this->food = ExpenseCategory::create(['name' => 'Groceries', 'user_id' => $this->user->id]);
        $this->family = PersonalExpenseCategory::create(['name' => 'Household', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function normal(float $amount, array $values = []): Expense
    {
        return Expense::create(['user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => '2026-12-20', 'time' => '10:00', 'description' => 'Rice', 'payment_method' => 'Cash', ...$values]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function personal(float $amount, array $values = []): PersonalExpense
    {
        return PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $this->family->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => '2026-12-20', 'time' => '10:00', 'description' => 'Medicine', 'payment_method' => 'Cash', 'done_by' => 'Me', 'is_voluntary' => false, ...$values]);
    }

    private function fuel(float $amount): FuelEntry
    {
        return FuelEntry::create(['user_id' => $this->user->id, 'date' => '2026-12-20', 'time' => '09:00', 'amount' => $amount, 'litres' => 2, 'price_per_litre' => $amount / 2, 'payment_method' => 'Cash']);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function seen(string $route, string $key, array $query = []): mixed
    {
        return $this->get(route($route, $query))->assertOk()->viewData($key);
    }

    private function addOnesThatDoNotCount(): void
    {
        $oldNormal = ExpenseCategory::create(['name' => 'Old', 'user_id' => $this->user->id, 'is_archived' => true]);
        $oldPersonal = PersonalExpenseCategory::create(['name' => 'Old', 'user_id' => $this->user->id, 'is_archived' => true]);
        foreach ([['is_archived' => true], ['is_closed' => true], ['is_voluntary' => true]] as $values) {
            $this->normal(1000, $values);
            $this->personal(1000, $values);
        }
        $this->normal(1000, ['category_id' => $oldNormal->id]);
        $this->personal(1000, ['category_id' => $oldPersonal->id]);
    }

    public function test_normal_expenses_have_the_same_total_on_every_page(): void
    {
        $bill = $this->normal(100, ['gst_amount' => 5]);
        $this->normal(40, ['parent_id' => $bill->id]);
        $this->normal(20, ['category_id' => null]);
        $this->addOnesThatDoNotCount();
        app(SpendingLimitService::class)->set($this->user->id, 'normal', 0, 'month', false, today(), 5000);

        $dashboard = $this->get(route('dashboard', ['period' => 'month']))->assertOk();
        $this->assertSame([
            'dashboard month' => 125.0, 'dashboard week' => 125.0, 'dashboard card' => 125.0, 'dashboard today' => 125.0, 'day box' => 125.0,
            'hub' => 125.0, 'analytics' => 125.0, 'drilldown' => 125.0, 'reports' => 125.0, 'breakdown' => 125.0, 'calculate' => 125.0, 'all expenses' => 125.0, 'expenses page' => 125.0, 'limit' => 125.0, 'chart' => 125.0,
        ], array_map(floatval(...), [
            'dashboard month' => $dashboard->viewData('monthlyExpensesTotal'),
            'dashboard week' => $dashboard->viewData('weeklyExpensesTotal'),
            'dashboard card' => $dashboard->viewData('expensesTotal'),
            'dashboard today' => $this->seen('dashboard', 'expensesTotal'),
            'day box' => $dashboard->viewData('workings')['expenses'],
            'hub' => $this->seen('finance.index', 'spent', ['view' => 'normal'])['total'],
            'analytics' => $this->seen('analytics.index', 'totalPeriodSpending'),
            'drilldown' => $this->getJson(route('analytics.drilldown'))->assertOk()->json('total'),
            'reports' => $this->seen('reports.index', 'totalExpenses'),
            'breakdown' => $this->seen('expenses.breakdown', 'totalNormalSpend'),
            'calculate' => $this->getJson(route('expenses.calculate-category', ['period' => 'month']))->assertOk()->json('overall_total'),
            'all expenses' => $this->seen('all-expenses.index', 'normalTotal'),
            'expenses page' => $this->seen('expenses.index', 'totalAmount'),
            'limit' => app(SpendingLimitService::class)->status($this->user->id, [], 'normal')[0]['spent'],
            'chart' => $this->getJson(route('dashboard.chart-data', ['range' => 'month']))->assertOk()->json('total'),
        ]));

        $this->assertSame(125.0, (float) $dashboard->viewData('monthlyCategoryBreakdown')->sum('total'));
        $this->assertSame(125.0, (float) $dashboard->viewData('monthlyPaymentBreakdown')->sum('total'));
        $this->assertSame(['voluntary' => 1000.0, 'settled' => 1000.0], $this->seen('analytics.index', 'notCounted'));
        $this->assertSame(['amount' => 1000.0, 'back' => 0.0, 'count' => 1], $dashboard->viewData('closedInMonth'));
    }

    public function test_personal_expenses_have_the_same_total_on_every_page(): void
    {
        $this->personal(100, ['gst_amount' => 5]);
        $this->addOnesThatDoNotCount();

        $this->assertSame(array_fill_keys(['hub', 'analytics', 'drilldown', 'reports', 'all expenses', 'personal page', 'this month'], 105.0), array_map(floatval(...), [
            'hub' => $this->seen('finance.index', 'spent', ['view' => 'personal'])['total'],
            'analytics' => $this->seen('analytics.index', 'totalPeriodSpending', ['expense_type' => 'personal']),
            'drilldown' => $this->getJson(route('analytics.drilldown', ['type' => 'personal']))->assertOk()->json('total'),
            'reports' => $this->seen('reports.index', 'totalExpenses', ['expense_type' => 'personal']),
            'all expenses' => $this->seen('all-expenses.index', 'personalTotal'),
            'personal page' => $this->seen('personal-expenses.index', 'totalAmount'),
            'this month' => $this->seen('personal-expenses.index', 'monthAmount'),
        ]));
        $this->assertSame(2000.0, $this->seen('personal-expenses.index', 'notCounted'));
    }

    private function moneyBack(Expense|PersonalExpense $expense, float $amount, string $kind = MoneyBack::KIND_REFUND): void
    {
        $key = $expense instanceof Expense ? 'expense_id' : 'personal_expense_id';
        MoneyBack::create(['user_id' => $this->user->id, 'kind' => $kind, $key => $expense->id, 'amount' => $amount, 'payment_method' => 'Cash', 'date' => '2026-12-20', 'person' => 'Ravi']);
    }

    public function test_a_refund_lowers_a_normal_expense_on_every_page(): void
    {
        $bill = $this->normal(495, ['gst_amount' => 5, 'classification' => 'necessary']);
        $this->moneyBack($bill, 60);
        $this->moneyBack($bill, 40, MoneyBack::KIND_PAID_BACK);
        $this->normal(20);
        app(SpendingLimitService::class)->set($this->user->id, 'normal', 0, 'month', false, today(), 5000);

        $dashboard = $this->get(route('dashboard', ['period' => 'month']))->assertOk()->assertSee('₹100.00 back');
        $this->assertSame(array_fill_keys([
            'dashboard month', 'dashboard week', 'dashboard card', 'day box', 'month breakdown', 'payment breakdown', 'hub', 'hub category', 'analytics', 'analytics days',
            'drilldown', 'reports', 'breakdown', 'calculate', 'all expenses', 'expenses page', 'expenses bulk bar', 'limit', 'chart', 'chart breakdown', 'classification', 'calendar',
        ], 420.0), array_map(floatval(...), [
            'dashboard month' => $dashboard->viewData('monthlyExpensesTotal'),
            'dashboard week' => $dashboard->viewData('weeklyExpensesTotal'),
            'dashboard card' => $dashboard->viewData('expensesTotal'),
            'day box' => $dashboard->viewData('workings')['expenses'],
            'month breakdown' => $dashboard->viewData('monthlyCategoryBreakdown')->sum('total'),
            'payment breakdown' => $dashboard->viewData('monthlyPaymentBreakdown')->sum('total'),
            'hub' => $this->seen('finance.index', 'spent', ['view' => 'normal'])['total'],
            'hub category' => $this->seen('finance.index', 'spent', ['view' => 'normal'])['categories']->sum('total'),
            'analytics' => $this->seen('analytics.index', 'totalPeriodSpending'),
            'analytics days' => array_sum($this->seen('analytics.index', 'expensesByDayMap')),
            'drilldown' => $this->getJson(route('analytics.drilldown'))->assertOk()->json('total'),
            'reports' => $this->seen('reports.index', 'totalExpenses'),
            'breakdown' => $this->seen('expenses.breakdown', 'totalNormalSpend'),
            'calculate' => $this->getJson(route('expenses.calculate-category', ['period' => 'month']))->assertOk()->json('overall_total'),
            'all expenses' => $this->seen('all-expenses.index', 'normalTotal'),
            'expenses page' => $this->seen('expenses.index', 'ownedTotalAmount'),
            'expenses bulk bar' => $this->seen('expenses.index', 'bulkTotal'),
            'limit' => app(SpendingLimitService::class)->status($this->user->id, [], 'normal')[0]['spent'],
            'chart' => $this->getJson(route('dashboard.chart-data', ['range' => 'month']))->assertOk()->json('total'),
            'chart breakdown' => $this->getJson(route('dashboard.chart-breakdown', ['start' => '2026-12-01', 'end' => '2026-12-31']))->assertOk()->json('total'),
            'classification' => $this->seen('classification.print', 'totalAmount'),
            'calendar' => $this->seen('calendar', 'days')->get('2026-12-20')->where('kind', 'expense')->sum('amount'),
        ]));

        $this->get(route('finance.index', ['view' => 'normal']))->assertOk()->assertSee('₹100.00 back');
        $this->get(route('calendar', ['date' => '2026-12-20']))->assertOk()->assertSee('₹100.00 back');
        $this->get(route('analytics.index'))->assertOk()->assertSee('₹100.00 back');
        $this->get(route('all-expenses.index'))->assertOk()->assertSee('₹100.00 back');
        $this->assertEquals(100, $this->getJson(route('analytics.drilldown'))->json('back'));
        // The bin of the net amount, not of the bill
        $this->assertSame(1, $this->getJson(route('analytics.drilldown', ['bin_min' => 250, 'bin_max' => 499.99]))->json('count'));
        $this->get(route('reports.pdf', ['put' => ['expenses'], 'show' => ['list']]))->assertOk()->assertSee('₹100 back')->assertSee('₹420');
    }

    public function test_a_refund_lowers_a_personal_expense_and_its_normal_copy_once(): void
    {
        Setting::setVal('show_personal_expenses_in_dashboard', true, 'boolean');
        $medicine = $this->personal(500);
        $this->moneyBack($medicine, 100);
        $medicine->syncLinkedNormalExpense();
        app(SpendingLimitService::class)->set($this->user->id, 'personal', 0, 'month', false, today(), 5000);

        $dashboard = $this->get(route('dashboard', ['period' => 'month']))->assertOk();
        $this->assertSame(array_fill_keys(['dashboard', 'hub personal', 'hub normal', 'hub all', 'copied', 'analytics', 'drilldown', 'reports', 'all expenses', 'personal page', 'limit'], 400.0), array_map(floatval(...), [
            'dashboard' => $dashboard->viewData('monthlyExpensesTotal'),
            'hub personal' => $this->seen('finance.index', 'spent', ['view' => 'personal'])['total'],
            'hub normal' => $this->seen('finance.index', 'spent', ['view' => 'normal'])['total'],
            'hub all' => $this->seen('finance.index', 'spent')['total'],
            'copied' => $this->seen('finance.index', 'spent')['copied'],
            'analytics' => $this->seen('analytics.index', 'totalPeriodSpending', ['expense_type' => 'personal']),
            'drilldown' => $this->getJson(route('analytics.drilldown', ['type' => 'personal']))->assertOk()->json('total'),
            'reports' => $this->seen('reports.index', 'totalExpenses', ['expense_type' => 'personal']),
            'all expenses' => $this->seen('all-expenses.index', 'personalTotal'),
            'personal page' => $this->seen('personal-expenses.index', 'totalAmount'),
            'limit' => app(SpendingLimitService::class)->status($this->user->id, [], 'personal')[0]['spent'],
        ]));
    }

    public function test_money_back_on_a_shared_bill_comes_off_my_part_in_who_paid(): void
    {
        $bill = $this->personal(500);
        $bill->payers()->createMany([['name' => 'Appa', 'amount_given' => 200, 'payment_method' => 'Cash'], ['name' => 'Me', 'amount_given' => 300, 'payment_method' => 'Cash']]);
        $this->moneyBack($bill, 100);

        $spent = $this->seen('finance.index', 'spent', ['view' => 'personal']);

        $this->assertSame(['Appa' => 200.0, 'Me' => 200.0], $spent['people']->mapWithKeys(fn (array $line): array => [$line['name'] => $line['total']])->sortKeys()->all());
        $this->assertSame([400.0, 100.0], [$spent['total'], $spent['back']]);
    }

    public function test_money_given_back_lowers_an_income_on_every_page(): void
    {
        $income = Income::create(['user_id' => $this->user->id, 'amount' => 1000, 'source' => 'Salary', 'date' => '2026-12-20', 'payment_method' => 'Cash']);
        MoneyBack::create(['user_id' => $this->user->id, 'kind' => MoneyBack::KIND_GIVEN_BACK, 'income_id' => $income->id, 'amount' => 100, 'payment_method' => 'Cash', 'date' => '2026-12-20', 'person' => 'Ravi']);

        $dashboard = $this->get(route('dashboard', ['period' => 'month']))->assertOk()->assertSee('₹100.00 given back');
        $this->assertSame(array_fill_keys(['dashboard received', 'dashboard week', 'dashboard month', 'surplus', 'day box', 'hub', 'reports', 'analytics', 'income page'], 900.0), array_map(floatval(...), [
            'dashboard received' => $dashboard->viewData('moneyReceived'),
            'dashboard week' => $dashboard->viewData('weeklyIncomeTotal'),
            'dashboard month' => $dashboard->viewData('monthlyIncomeTotal'),
            'surplus' => $dashboard->viewData('totalIncomeSurplus'),
            'day box' => $dashboard->viewData('workings')['income'],
            'hub' => $this->seen('finance.index', 'stats')['total_income'],
            'reports' => $this->seen('reports.index', 'totalIncome'),
            'analytics' => array_sum($this->seen('analytics.index', 'incomeByDay')),
            'income page' => $this->seen('income.index', 'totalAmount'),
        ]));

        $this->get(route('finance.index'))->assertOk()->assertSee('₹100.00 given back');
        $this->get(route('reports.index'))->assertOk()->assertSee('₹100.00 given back');
        $this->get(route('reports.pdf', ['put' => ['income'], 'show' => ['list']]))->assertOk()->assertSee('₹100 given back is already taken off.')->assertSee('₹900')->assertDontSee('₹1,000');
        Carbon::setTestNow('2026-12-21 10:00:00');
        $this->get(route('daily-balances.statement', ['from' => '2026-12-01', 'to' => '2026-12-21', 'types' => ['Cash']]))->assertOk()
            // The register keeps the whole income, with what was given back as money out
            ->assertSee('✓ Income total ₹1,000.00 matches the register above.', false)
            ->assertSee('<td class="num">₹900.00</td>', false);
    }

    public function test_income_of_an_archived_category_counts_nowhere(): void
    {
        $old = IncomeCategory::create(['name' => 'Old', 'user_id' => $this->user->id, 'is_archived' => true]);
        foreach ([[500, null], [900, $old->id]] as [$amount, $category]) {
            Income::create(['user_id' => $this->user->id, 'amount' => $amount, 'category_id' => $category, 'source' => 'Salary', 'date' => '2026-12-20', 'payment_method' => 'Cash']);
        }

        $this->assertSame(500.0, $this->seen('dashboard', 'monthlyIncomeTotal'));
        $this->assertSame(500.0, $this->seen('finance.index', 'stats')['total_income']);
        $this->assertSame(500.0, (float) $this->seen('reports.index', 'totalIncome'));
        $this->assertSame(500.0, (float) array_sum($this->seen('analytics.index', 'incomeByDay')));
    }

    public function test_voluntary_parts_of_a_bill_are_not_added_to_the_voluntary_number_again(): void
    {
        $gift = $this->normal(500, ['is_voluntary' => true]);
        $this->normal(200, ['is_voluntary' => true, 'parent_id' => $gift->id]);
        $this->normal(90, ['is_voluntary' => true, 'is_archived' => true]);

        $this->assertSame(500.0, $this->seen('finance.index', 'stats')['voluntary_spend']);
        $this->assertSame(500.0, $this->seen('dashboard', 'monthlyVoluntaryExpenses'));
        $this->assertSame(500.0, $this->seen('analytics.index', 'notCounted')['voluntary']);
    }

    public function test_a_personal_expense_with_a_normal_copy_counts_once_where_both_lists_are_added(): void
    {
        Setting::setVal('show_personal_expenses_in_dashboard', true, 'boolean');
        $this->normal(50);
        $this->personal(30);
        $this->personal(200)->syncLinkedNormalExpense();

        $dashboard = $this->get(route('dashboard', ['period' => 'month']))->assertOk();
        $breakdown = $this->getJson(route('dashboard.chart-breakdown', ['start' => '2026-12-01', 'end' => '2026-12-31']))->assertOk();
        $this->assertSame(array_fill_keys(['hub', 'all expenses', 'dashboard card', 'dashboard month', 'chart', 'chart breakdown', 'classification'], 280.0), array_map(floatval(...), [
            'hub' => $this->seen('finance.index', 'spent')['total'],
            'all expenses' => $this->seen('all-expenses.index', 'combinedTotal'),
            'dashboard card' => $dashboard->viewData('expensesTotal'),
            'dashboard month' => $dashboard->viewData('monthlyExpensesTotal'),
            'chart' => $this->getJson(route('dashboard.chart-data', ['range' => 'month']))->assertOk()->json('total'),
            'chart breakdown' => $breakdown->json('total'),
            'classification' => $this->seen('classification.print', 'totalAmount', ['domain' => 'all']),
        ]));
        // The lists still show both
        $this->assertCount(4, $this->seen('all-expenses.index', 'allTransactions'));
    }

    public function test_petrol_that_is_also_an_expense_is_taken_off_once(): void
    {
        $fuel = $this->fuel(300);
        $this->assertSame(-300.0, $this->seen('dashboard', 'workings')['net']);

        $this->post(route('petrol.link-expense', $fuel))->assertSessionHas('success');

        $workings = $this->seen('dashboard', 'workings');
        $this->assertSame([300.0, 300.0, -300.0], [$workings['expenses'], $workings['fuel'], $workings['net']]);
    }

    public function test_logging_a_fill_uses_the_petrol_expense_that_was_typed_in_already(): void
    {
        $other = $this->normal(300, ['description' => 'Rice']);
        $typed = $this->normal(300, ['description' => 'Petrol for the scooter']);

        $first = $this->fuel(300);
        $this->post(route('petrol.link-expense', $first))->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'counts once'));
        $this->assertSame($typed->id, $first->fresh()->expense_id);
        $this->assertSame(2, Expense::count());

        // A second fill of the same price is a purchase of its own
        $second = $this->fuel(300);
        $this->post(route('petrol.link-expense', $second));
        $this->assertNotContains($second->fresh()->expense_id, [null, $typed->id, $other->id]);
        $this->assertSame(3, Expense::count());
    }

    public function test_petrol_in_the_personal_list_and_a_logged_fill_are_one_expense(): void
    {
        $personal = $this->personal(400, ['description' => 'Petrol']);
        $fuel = $this->fuel(400);

        $this->post(route('petrol.link-expense', $fuel));

        $this->assertSame($personal->fresh()->expense_id, $fuel->fresh()->expense_id);
        $this->assertSame(1, Expense::count());
        $this->assertSame(400.0, $this->seen('finance.index', 'spent')['total']);
    }

    public function test_an_archived_expense_is_not_taken_off_the_wallet_like_in_the_cash_register(): void
    {
        $wallet = PaymentWallet::create(['user_id' => $this->user->id, 'payment_method' => 'Cash', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        $this->normal(280)->update(['is_archived' => true]);
        $this->normal(50);

        $this->assertSame(950.0, app(WalletService::class)->balanceFor($this->user->id, $wallet));
    }

    public function test_the_csv_keeps_every_expense_and_says_which_ones_do_not_count(): void
    {
        $this->normal(10);
        $this->normal(20, ['is_closed' => true]);

        $lines = array_map(str_getcsv(...), array_filter(explode("\n", $this->get(route('reports.export', ['module' => 'expenses']))->assertOk()->streamedContent())));
        $this->assertSame(['Not counted in totals', '', 'settled'], array_map(fn (array $line): string => end($line), $lines));
    }

    public function test_the_archived_tab_totals_everything_it_lists(): void
    {
        $add = fn (string $name, int $amount, array $more = []) => Expense::create(['user_id' => $this->user->id, 'date' => today(), 'amount' => $amount, 'description' => $name, 'payment_method' => 'Cash', ...$more]);
        $add('Still there', 1000);
        $add('Put away', 100, ['is_archived' => true]);
        $add('Put away and settled', 20, ['is_archived' => true, 'is_closed' => true]);
        $add('Thrown out', 200)->delete();
        $add('Thrown out voluntary', 3, ['is_voluntary' => true])->delete();

        $page = $this->get(route('expenses.index', ['status' => 'archived']));

        $this->assertSame([323.0, 4], [$page->viewData('totalAmount'), $page->viewData('totalCount')]);
        $this->assertSame(323.0, $page->viewData('ownedTotalAmount'));
        $page->assertDontSee('Total without settled');
        $this->assertSame(1000.0, $this->get(route('expenses.index'))->viewData('totalAmount'));
    }
}
