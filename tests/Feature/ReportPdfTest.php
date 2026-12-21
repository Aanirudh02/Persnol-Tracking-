<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessService;
use App\Services\FinanceHubService;
use App\Services\SpendingLimitService;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Make a PDF" and the sheet it opens.
 */
class ReportPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = $this->person();
        $this->actingAs($this->user);
    }

    private function person(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([Role::where('name', 'User')->sole()->id]);

        return $user;
    }

    /**
     * December: income 5,000, normal expenses 1,192 of which 1,150 is a copy, personal expenses 1,450.
     */
    private function fillMonth(User $user): void
    {
        $same = ['user_id' => $user->id, 'date' => '2026-12-18', 'payment_method' => 'UPI'];
        Income::create([...$same, 'amount' => 5000, 'source' => 'Salary', 'description' => 'December salary']);
        Expense::create([...$same, 'amount' => 40, 'gst_amount' => 2, 'description' => 'Lunch']);
        Expense::create([...$same, 'amount' => 500, 'description' => 'A gift', 'is_voluntary' => true]);
        $copy = Expense::create([...$same, 'amount' => 1150, 'description' => 'Electricity bill']);
        PersonalExpense::create([...$same, 'amount' => 1150, 'description' => 'Electricity bill', 'done_by' => 'Me', 'expense_id' => $copy->id]);
        PersonalExpense::create([...$same, 'amount' => 300, 'description' => 'Milk', 'done_by' => 'Me']);
        Expense::create([...$same, 'date' => '2026-11-10', 'amount' => 75, 'description' => 'Lunch in November']);
    }

    private function hide(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('permission_user')->insert(['user_id' => $this->user->id, 'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'), 'others' => false, 'allowed' => false]);
        }
        app(AccessService::class)->begin($this->user);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, float>
     */
    private function totals(string $page, array $query = []): array
    {
        return array_map(fn (array $section): float => $section['total'], $this->get(route($page, $query))->assertOk()->viewData('money'));
    }

    public function test_opened_first_it_is_this_month_with_everything_but_limits(): void
    {
        $this->fillMonth($this->user);
        $this->fillMonth($this->person());

        $page = $this->get(route('reports.make'))->assertSeeInOrder(['Make a PDF', '1 to 31 December 2026', 'Income', '₹5,000', 'Expenses', '1 entry of ₹1,150 is also in Personal expenses and counted there.', '₹42', 'Personal expenses', '2 entries', '₹1,450', 'No limit in these dates']);

        $this->assertSame(['income', 'expenses', 'personal'], $page->viewData('put'));
        $this->assertSame(['charts', 'tallies', 'list'], $page->viewData('show'));
    }

    public function test_an_expense_in_both_lists_counts_once_like_in_the_finance_hub(): void
    {
        $this->fillMonth($this->user);
        $hub = fn (string $view): float => app(FinanceHubService::class)->month($this->user->id, $view, Carbon::parse('2026-12-01'))['total'];

        $together = $this->totals('reports.pdf', ['put' => ['expenses', 'personal']]);
        $alone = $this->totals('reports.pdf', ['put' => ['expenses']]);

        $this->assertSame(['expenses' => 42.0, 'personal' => 1450.0], $together);
        $this->assertSame(['expenses' => 1192.0], $alone);
        $this->assertSame([1492.0, 1192.0, 1450.0], [$hub('all'), $hub('normal'), $hub('personal')]);
    }

    public function test_income_is_the_income_of_the_finance_hub(): void
    {
        $this->fillMonth($this->user);
        $archived = IncomeCategory::create(['user_id' => $this->user->id, 'name' => 'Old', 'is_archived' => true]);
        Income::create(['user_id' => $this->user->id, 'category_id' => $archived->id, 'amount' => 900, 'source' => 'Old', 'date' => '2026-12-05', 'payment_method' => 'Cash']);
        MoneyBack::create(['user_id' => $this->user->id, 'income_id' => Income::where('amount', 5000)->sole()->id, 'kind' => MoneyBack::KIND_GIVEN_BACK, 'amount' => 200, 'date' => '2026-12-18', 'payment_method' => 'UPI']);

        $this->assertSame(['income' => 4800.0], $this->totals('reports.pdf', ['put' => ['income']]));
        $this->assertSame(4800.0, $this->get(route('finance.index'))->assertOk()->viewData('stats')['total_income']);
        $this->get(route('reports.pdf', ['put' => ['income'], 'show' => ['tallies']]))->assertSeeInOrder(['₹200 given back is already taken off', 'Tallied with expenses', 'December salary', '₹4,800', '₹0', '₹4,800']);
    }

    public function test_the_sheet_has_what_was_ticked(): void
    {
        $this->fillMonth($this->user);
        $all = ['put' => ['income', 'expenses', 'personal', 'limits'], 'show' => ['list', 'tallies', 'charts']];

        $this->get(route('reports.pdf', $all))->assertOk()
            ->assertSeeInOrder([$this->user->name, 'Made on 19 December 2026', 'Report, December 2026', '1 to 31 December 2026', 'Left after both', '₹3,508', 'Tallied with expenses', 'Every entry', 'December salary', 'Total, 1 entry', 'Lunch', 'Milk', 'Limits', 'No limit in these dates.'])
            ->assertDontSee('A gift')->assertDontSee('Lunch in November');
        $this->get(route('reports.pdf', ['put' => ['income'], 'show' => ['charts']]))->assertOk()
            ->assertSee('Income report, December 2026')->assertDontSee('Every entry')->assertDontSee('Tallied with expenses')->assertDontSee('Left after both');
    }

    public function test_more_spent_than_came_in_and_nothing_at_all(): void
    {
        $three = ['put' => ['income', 'expenses', 'personal']];
        $this->get(route('reports.pdf', $three))->assertOk()->assertSeeInOrder(['Left after both', '₹0', 'Nothing in these dates.']);

        $this->fillMonth($this->user);
        Income::query()->update(['amount' => 1000]);

        $this->get(route('reports.pdf', $three))->assertOk()->assertSeeInOrder(['Spent more than came in', '₹492']);
    }

    public function test_only_what_the_person_may_see(): void
    {
        $this->fillMonth($this->user);
        $this->hide('personal-expenses.view', 'income.view', 'reports.view');

        // The copy is a normal expense for who cannot see the personal list
        $this->get(route('reports.make', ['put' => ['income', 'expenses', 'personal']]))->assertOk()
            ->assertViewHas('put', ['expenses'])->assertViewHas('parts', ['expenses' => 'Expenses', 'limits' => 'Limits'])
            ->assertSee('₹1,192')->assertDontSee('Personal expenses and counted')->assertDontSee('Tallies');
        $this->get(route('reports.pdf', ['put' => ['income', 'personal']]))->assertRedirect()->assertSessionHas('error', 'Tick at least one report.');
        $this->get(route('reports.export', ['module' => 'expenses']))->assertOk();
        $this->get(route('reports.export', ['module' => 'income']))->assertForbidden();
        $this->get(route('reports.export', ['module' => 'expenses', 'expense_type' => 'personal']))->assertForbidden();

        $this->hide('expenses.view');
        $this->get(route('reports.make'))->assertForbidden();
        $this->get(route('reports.pdf', ['put' => ['expenses']]))->assertForbidden();
    }

    public function test_guests_have_to_sign_in(): void
    {
        auth()->logout();

        $this->get(route('reports.pdf'))->assertRedirect(route('login'));
    }

    public function test_odd_addresses_do_no_harm(): void
    {
        $this->get(route('reports.make', ['put' => [['x']], 'show' => 'list', 'period' => ['y'], 'from_date' => '2026-02-31']))->assertOk()
            ->assertViewHas('put', [])->assertViewHas('show', ['list']);
        $this->get(route('reports.pdf', ['put' => ['petrol']]))->assertRedirect();
    }

    public function test_each_list_has_its_csv_for_the_same_days(): void
    {
        $this->fillMonth($this->user);

        $this->get(route('reports.make', ['period' => 'last_month']))
            ->assertSee(route('reports.export', ['module' => 'personal_expenses', 'preset' => 'custom', 'from_date' => '2026-11-01', 'to_date' => '2026-11-30']));
        $this->get(route('reports.make', ['period' => 'all']))
            ->assertSee(route('reports.export', ['module' => 'expenses', 'preset' => 'custom', 'from_date' => '2026-11-10', 'to_date' => '2026-12-18']));
    }

    public function test_limits_of_the_chosen_days_up_to_today(): void
    {
        $limits = app(SpendingLimitService::class);
        $food = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Food out']);
        $limits->set($this->user->id, 'normal', 0, 'month', false, Carbon::parse('2026-11-01'), 1000);
        $limits->set($this->user->id, 'normal', $food->id, 'week', false, Carbon::parse('2026-12-07'), 50);
        $limits->set($this->user->id, 'normal', 0, 'day', false, Carbon::parse('2026-12-01'), 45);
        $this->fillMonth($this->user);
        Expense::where('description', 'Lunch')->update(['category_id' => $food->id]);

        $rows = fn (array $query): array => $this->get(route('reports.pdf', ['put' => ['limits'], ...$query]))->assertOk()->viewData('limits')
            ->map(fn (array $row): array => [$row['label'], $row['name'], $row['limit'], $row['spent'], $row['left'], $row['over']])->all();

        $this->assertSame([
            ['All expenses', 'December 2026', 1000.0, 1192.0, -192.0, 1],
            ['All expenses', '19 days', 45.0, 1192.0, null, 1],
            ['Food out', '07 Dec to 13 Dec 2026', 50.0, 0.0, 50.0, 0],
            ['Food out', '14 Dec to 20 Dec 2026', 50.0, 42.0, 8.0, 0],
        ], $rows(['period' => 'month']));
        $this->assertSame([['All expenses', 'November 2026', 1000.0, 75.0, 925.0, 0]], $rows(['period' => 'last_month']));
        $this->assertSame([], $rows(['from_date' => '2027-01-01', 'to_date' => '2027-01-31']));
        $this->get(route('reports.pdf', ['put' => ['limits']]))->assertSeeInOrder(['Limits, December 2026', 'Normal, all expenses', '₹192', 'over', '1 went over']);
        $this->get(route('reports.make'))->assertSee('2 limits, and what was spent');
    }

    public function test_the_reports_page_has_a_button_for_the_same_days(): void
    {
        $this->get(route('reports.index', ['preset' => 'last_month']))->assertOk()
            ->assertSee(route('reports.make', ['from_date' => '2026-11-01', 'to_date' => '2026-11-30']));
    }

    #[DataProvider('periods')]
    public function test_dates_in_words(array $query, string $days, string $title): void
    {
        $dates = DateFilter::fromRequest(new Request($query));

        $this->assertSame([$days, $title], [$dates->days(), $dates->title()]);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
     */
    public static function periods(): array
    {
        $dates = fn (?string $from, ?string $to): array => array_filter(['from_date' => $from, 'to_date' => $to]);

        return [
            'a month' => [['period' => 'month'], '1 to 31 December 2026', 'December 2026'],
            'an old month' => [$dates('2024-02-01', '2024-02-29'), '1 to 29 February 2024', 'February 2024'],
            'a year' => [['period' => 'year'], '1 January to 31 December 2026', '2026'],
            'all time' => [['period' => 'all'], 'All time', 'All time'],
            'one day' => [$dates('2026-12-05', '2026-12-05'), '5 December 2026', '5 December 2026'],
            'part of a month' => [$dates('2026-12-05', '2026-12-09'), '5 to 9 December 2026', '5 to 9 December 2026'],
            'two months' => [$dates('2026-11-01', '2026-12-31'), '1 November to 31 December 2026', '1 November to 31 December 2026'],
            'two years' => [$dates('2025-12-01', '2026-01-31'), '1 December 2025 to 31 January 2026', '1 December 2025 to 31 January 2026'],
            'only a start' => [$dates('2026-12-05', null), 'From 5 December 2026', 'From 5 December 2026'],
            'only an end' => [$dates(null, '2026-12-05'), 'Until 5 December 2026', 'Until 5 December 2026'],
        ];
    }
}
