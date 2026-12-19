<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\Role;
use App\Models\User;
use App\Services\ReportCharts;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The charts of the PDF sheet.
 */
class ReportChartsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ReportCharts $charts;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
        $this->charts = app(ReportCharts::class);
    }

    /**
     * @param  list<array{0: string, 1: float, 2?: string}>  $entries  day, amount, category
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(array $entries): Collection
    {
        return collect($entries)->map(fn (array $entry): array => [
            'date' => Carbon::parse($entry[0]), 'amount' => (float) $entry[1], 'category' => $entry[2] ?? 'Food', 'color' => '#f97316', 'method' => 'Cash', 'name' => 'Something',
        ]);
    }

    /**
     * @return list<array{0: string, 1: float}>
     */
    private function columns(?array $chart): array
    {
        return array_map(fn (array $column): array => [$column['label'], $column['total']], $chart['columns']);
    }

    private function spend(string $date, float $amount, ?ExpenseCategory $category = null): Expense
    {
        return Expense::create(['user_id' => $this->user->id, 'category_id' => $category?->id, 'amount' => $amount, 'date' => $date, 'description' => 'Lunch', 'payment_method' => 'Cash']);
    }

    private function earn(string $date, float $amount, string $source = 'Salary', string $method = 'UPI'): Income
    {
        return Income::create(['user_id' => $this->user->id, 'amount' => $amount, 'date' => $date, 'source' => $source, 'description' => $source, 'payment_method' => $method]);
    }

    public function test_weeks_of_a_month_start_on_monday_and_stop_today(): void
    {
        $rows = $this->rows([['2026-12-01', 120], ['2026-12-06', 80], ['2026-12-07', 50], ['2026-12-18', 10]]);

        $chart = $this->charts->stacks($rows, DateFilter::between('2026-12-01', '2026-12-31'));

        $this->assertSame('Week by week', $chart['title']);
        $this->assertSame([['1 to 6', 200.0], ['7 to 13', 50.0], ['14 to 19', 10.0]], $this->columns($chart));
    }

    public function test_longer_times_are_months_and_then_years(): void
    {
        $months = $this->charts->stacks($this->rows([['2026-01-31', 5], ['2026-12-01', 7]]), DateFilter::between('2026-01-01', '2026-12-31'));
        $years = $this->charts->stacks($this->rows([['2024-05-01', 5], ['2026-12-01', 7]]), DateFilter::between('2024-01-01', '2026-12-31'));

        $this->assertSame(['Month by month', 12, ['Jan', 5.0], ['Dec', 7.0]], [$months['title'], count($months['columns']), $this->columns($months)[0], $this->columns($months)[11]]);
        $this->assertSame([['2024', 5.0], ['2025', 0.0], ['2026', 7.0]], $this->columns($years));
        $this->assertNull($this->charts->stacks($this->rows([['2026-12-05', 5]]), DateFilter::between('2026-12-05', '2026-12-05')));
    }

    public function test_many_categories_are_put_together_and_nothing_is_lost(): void
    {
        $rows = $this->rows(array_map(fn (int $number): array => ['2026-12-0'.(1 + $number % 9), 100 - $number, "Category {$number}"], range(1, 20)));

        $totals = $this->charts->totals($rows);
        $few = $this->charts->few($totals);
        $stacks = $this->charts->stacks($rows, DateFilter::between('2026-12-01', '2026-12-31'));

        $this->assertCount(20, $totals);
        $this->assertSame(['Category 1', '13 more'], [$few[0]['name'], $few[7]['name']]);
        $this->assertSame([1790.0, 1790.0, 1790.0], [array_sum(array_column($totals, 'amount')), array_sum(array_column($few, 'amount')), array_sum(array_column($stacks['columns'], 'total'))]);
    }

    public function test_only_a_colour_goes_into_the_page(): void
    {
        $rows = collect([['date' => today(), 'amount' => 5.0, 'category' => 'A', 'color' => 'red;background:url(x)'], ['date' => today(), 'amount' => 3.0, 'category' => 'B', 'color' => '#ABCDEF'], ['date' => today(), 'amount' => 1.0, 'category' => 'C', 'color' => null]]);

        $this->assertSame([ReportCharts::GREY, '#ABCDEF', ReportCharts::GREY], array_column($this->charts->totals($rows), 'color'));
    }

    public function test_money_left_goes_below_zero_when_more_is_spent(): void
    {
        $december = DateFilter::between('2026-12-01', '2026-12-31');

        $chart = $this->charts->left($this->rows([['2026-12-10', 1000]]), $this->rows([['2026-12-02', 400], ['2026-12-12', 900]]), $december);

        $this->assertSame([-300.0, -400.0, '2 December'], [$chart['left'], $chart['lowest'], $chart['lowestOn']]);
        $this->assertSame(['−500', '−250', '0', '250', '500', '750'], array_column($chart['grid'], 'label'));
        $this->assertSame(['+₹1,000'], array_column($chart['labels'], 'text'));
        $this->assertSame(['1 Dec', '19 Dec'], [$chart['days'][0]['label'], end($chart['days'])['label']]);
        $this->assertNull($this->charts->left($this->rows([]), $this->rows([['2026-12-02', 400]]), $december));
        $this->assertNull($this->charts->left($this->rows([['2026-12-10', 1]]), $this->rows([]), DateFilter::between('2026-12-10', '2026-12-10')));
    }

    public function test_money_left_only_names_incomes_the_line_does_not_run_through(): void
    {
        $dates = DateFilter::between('2026-01-01', '2026-12-31');
        $income = $this->rows([['2026-03-01', 100], ['2026-03-20', 900], ['2026-09-01', 500]]);
        $labels = fn (int $width): array => array_column($this->charts->left($income, $this->rows([]), $dates, $width)['labels'], 'text');

        $this->assertSame(['+₹900', '+₹500'], $labels(700));
        $this->assertSame(['+₹900'], $labels(360));
    }

    public function test_where_the_income_went(): void
    {
        $spent = $this->rows([['2026-12-02', 300, 'Food'], ['2026-12-02', 100, 'Bus']]);

        $this->assertSame([['Food', 300.0], ['Bus', 100.0], ['Left', 600.0]], array_map(fn (array $part): array => [$part['name'], $part['amount']], $this->charts->went(1000, $spent)['parts']));
        $over = $this->charts->went(100, $spent);
        $this->assertSame([25.0, 300.0, ['Food', 'Bus']], [$over['width'], $over['over'], array_column($over['parts'], 'name')]);
        $this->assertNull($this->charts->went(0, $spent));
    }

    #[TestWith([0.0, '0'])]
    #[TestWith([999.4, '999'])]
    #[TestWith([999.6, '1K'])]
    #[TestWith([12345.0, '12.3K'])]
    #[TestWith([20000.0, '20K'])]
    #[TestWith([99960.0, '1L'])]
    #[TestWith([1250000.0, '12.5L'])]
    #[TestWith([30000000.0, '3Cr'])]
    #[TestWith([-1500.0, '−1.5K'])]
    public function test_short_amounts(float $amount, string $short): void
    {
        $this->assertSame($short, $this->charts->short($amount));
    }

    public function test_the_sheet_shows_every_chart(): void
    {
        $food = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Eating out', 'color' => '#12ab34']);
        $this->earn('2026-12-02', 1000);
        $this->earn('2026-10-02', 800);
        $this->spend('2026-12-03', 250, $food);
        $this->spend('2026-12-10', 50);

        $this->get(route('reports.pdf', ['put' => ['income', 'expenses'], 'show' => ['charts']]))->assertOk()
            ->assertSeeInOrder(['Expenses against income', '₹700 left', 'Where the income went', 'Eating out', '25%', 'Left', '70%', 'Month by month', 'Oct', 'Nov', 'Dec', 'The months before are there to compare.',
                'By source', 'By payment method', 'Money left, day by day', '₹700 left', 'Totals by category', 'Eating out', '83%', 'Week by week', '1 to 6'])
            ->assertSee('#12ab34')->assertDontSee('Every entry');
        $this->get(route('reports.pdf', ['put' => ['income', 'expenses'], 'show' => ['list']]))->assertOk()->assertDontSee('Where the income went')->assertDontSee('<svg class="rp-', false);
    }

    public function test_more_spent_than_income_and_no_income_at_all(): void
    {
        $this->spend('2026-12-03', 250);
        $charts = ['put' => ['income', 'expenses'], 'show' => ['charts']];

        $this->get(route('reports.pdf', $charts))->assertOk()->assertSeeInOrder(['₹250 over', 'Nothing in these dates.', 'Totals by category'])
            ->assertDontSee('Where the income went')->assertDontSee('Money left, day by day');

        $this->earn('2026-12-05', 100);
        $this->get(route('reports.pdf', $charts))->assertOk()->assertSeeInOrder(['₹150 over', '₹150 more was spent than came in.', '₹150 over', 'Lowest on 3 December: <span class="whitespace-nowrap">−₹250</span>.']);
    }

    public function test_an_empty_time_has_no_charts(): void
    {
        $this->get(route('reports.pdf', ['put' => ['income', 'expenses', 'personal'], 'show' => ['charts', 'tallies', 'list']]))->assertOk()->assertSee('Nothing in these dates.')->assertDontSee('Expenses against income')->assertDontSee('<svg class="rp-', false);
    }

    public function test_a_source_keeps_its_colour_whatever_the_dates(): void
    {
        $this->earn('2026-11-02', 10, '2024');
        $this->earn('2026-12-02', 10, 'Freelance', 'cash ');
        $this->earn('2026-12-03', 10, 'Other', 'Cash');

        $colors = fn (string $period, string $by): array => collect($this->charts->totals($this->get(route('reports.pdf', ['period' => $period, 'put' => ['income']]))->viewData('money')['income']['rows'], $by))->pluck('color', 'name')->all();

        $this->assertSame(['2024' => '#257de0', 'Freelance' => '#f47230', 'Other' => ReportCharts::GREY], $colors('all', 'category'));
        $this->assertSame(['Freelance' => '#f47230', 'Other' => ReportCharts::GREY], $colors('month', 'category'));
        $this->assertSame(['cash' => '#f47230'], $colors('month', 'method'));
    }

    public function test_money_left_says_what_is_counted_under_personal(): void
    {
        $this->earn('2026-12-02', 1000);
        $copy = $this->spend('2026-12-04', 400);
        PersonalExpense::create(['user_id' => $this->user->id, 'amount' => 400, 'date' => '2026-12-04', 'description' => 'Bill', 'payment_method' => 'Cash', 'done_by' => 'Me', 'expense_id' => $copy->id]);

        $this->assertSame(600.0, $this->get(route('reports.pdf', ['put' => ['income'], 'show' => ['charts']]))->viewData('left')['left']);
        $together = $this->get(route('reports.pdf', ['put' => ['income', 'expenses', 'personal'], 'show' => ['charts']]))->assertSee('Expenses counted under Personal expenses are not taken off.');
        $this->assertSame(1000.0, $together->viewData('left')['left']);
    }
}
