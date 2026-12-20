<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The standard filter box on Income, Expenses and Personal expenses. To-do has its own test.
 */
class FilterBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
    }

    /** One entry on each of these days: the last day of a month counts too */
    private const DAYS = ['Today' => '2026-12-19', 'Monday' => '2026-12-14', 'First' => '2026-12-01', 'Last of November' => '2026-11-30', 'January' => '2026-01-01', 'Last year' => '2025-12-31'];

    private function fill(string $page): void
    {
        foreach (self::DAYS as $name => $date) {
            $values = ['user_id' => $this->user->id, 'amount' => 10, 'date' => $date, 'description' => $name, 'payment_method' => 'Cash'];
            match ($page) {
                'income.index' => Income::create([...$values, 'source' => 'Salary']),
                'expenses.index' => Expense::create([...$values, 'classification' => 'necessary']),
                'personal-expenses.index' => PersonalExpense::create([...$values, 'done_by' => 'Me']),
            };
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function found(string $page, array $query): array
    {
        return $this->get(route($page, $query))->assertOk()->viewData($page === 'income.index' ? 'incomes' : 'expenses')->pluck('description')->all();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        return ['income' => ['income.index'], 'expenses' => ['expenses.index'], 'personal' => ['personal-expenses.index']];
    }

    #[DataProvider('pages')]
    public function test_every_period_and_own_dates(string $page): void
    {
        $this->fill($page);
        $all = array_keys(self::DAYS);

        $this->assertSame($all, $this->found($page, []));
        $this->assertSame(['Today'], $this->found($page, ['period' => 'today']));
        $this->assertSame(['Today', 'Monday', 'First'], $this->found($page, ['period' => 'month']));
        $this->assertSame(['Last of November'], $this->found($page, ['period' => 'last_month']));
        $this->assertSame(array_slice($all, 0, 5), $this->found($page, ['period' => 'year']));
        $this->assertSame(['First', 'Last of November'], $this->found($page, ['period' => 'custom', 'from_date' => '2026-11-30', 'to_date' => '2026-12-01']));
        $this->assertSame(['First', 'Last of November'], $this->found($page, ['from_date' => '2026-12-01', 'to_date' => '2026-11-30']));
        $this->assertSame(['Last year'], $this->found($page, ['to_date' => '2025-12-31']));
        $this->assertSame(['Today', 'Monday'], $this->found($page, ['period' => 'week']));
        $this->assertSame([], $this->found($page, ['period' => 'last_week']));
        $this->get(route($page, ['from_date' => '2026-12-07', 'to_date' => '2026-12-13']))->assertSee('<option value="last_week" selected>Last week</option>', false);
        // Links saved before
        $this->assertSame(['Last of November'], $this->found($page, ['month' => '2026-11']));
        $this->assertSame(['Today'], $this->found($page, ['period' => 'day']));
        // Not dates: everything, never an error
        $this->assertSame($all, $this->found($page, ['from_date' => 'x', 'month' => '2026-13', 'period' => 'nothing']));
    }

    #[DataProvider('pages')]
    public function test_the_box_shows_what_was_chosen(string $page): void
    {
        $this->fill($page);
        $this->get(route($page, ['period' => 'last_month', 'search' => 'november']))->assertOk()
            ->assertSee('data-filter-box', false)
            ->assertSee('<option value="last_month" selected>Last month</option>', false)
            ->assertSee('name="from_date" value="2026-11-01"', false)
            ->assertSee('name="to_date" value="2026-11-30"', false)
            ->assertSee('name="search" value="november"', false)
            ->assertSee('Last of November');
    }

    public function test_income_is_searched_in_four_fields_and_filtered(): void
    {
        foreach ([
            ['description' => 'Pay of the month', 'source' => 'Salary', 'payment_method' => 'UPI'],
            ['description' => 'Old phone', 'source' => 'Sale', 'payment_method' => 'Cash', 'notes' => 'Sold to a cousin'],
            ['description' => null, 'source' => 'sale ', 'payment_method' => 'Bank'],
        ] as $values) {
            Income::create(['user_id' => $this->user->id, 'amount' => 10, 'date' => '2026-12-19', ...$values]);
        }
        $count = fn (array $query): int => count($this->found('income.index', $query));

        $this->assertSame([1, 1, 2, 1, 0], array_map(fn (string $text): int => $count(['search' => $text]), ['PHONE', 'cousin', 'sale', 'bank', 'nothing']));
        $this->assertSame([2, 1, 1], [$count(['source' => 'Sale']), $count(['payment_method' => 'UPI']), $count(['source' => 'Sale', 'payment_method' => 'Cash'])]);
        // "sale " and "Sale" are one choice; the tabs follow the filter and keep it
        $page = $this->get(route('income.index', ['search' => 'sale', 'by' => 'source']));
        $this->assertCount(2, $page->viewData('choices')['source']);
        $this->assertSame(2, $page->viewData('tabs')[0]['count']);
        $page->assertSee(route('income.index', ['search' => 'sale', 'by' => 'source', 'tab' => 'sale']))->assertSee('name="by" value="source"', false);
        $this->get(route('income.index', ['search' => 'nothing']))->assertSee('No income records found. Try another word or period.');
    }

    public function test_the_views_of_expenses_stay_while_filtering(): void
    {
        $this->fill('expenses.index');
        $this->get(route('expenses.index', ['unlogged_only' => 1, 'closure' => 'open', 'status' => 'archived']))->assertOk()
            ->assertSee('<input type="hidden" name="unlogged_only" value="1">', false)
            ->assertSee('<input type="hidden" name="closure" value="open">', false)
            ->assertSee('<input type="hidden" name="status" value="archived">', false);
        $this->get(route('expenses.index', ['from_date' => '2026-11-01', 'to_date' => '2026-11-30']))->assertSee('This month', false)->assertSee('<option value="last_month" selected>', false);
        $this->get(route('expenses.index', ['from_date' => '2026-11-03', 'to_date' => '2026-11-30']))->assertSee('03 Nov 2026 to 30 Nov 2026');
    }
}
