<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\Role;
use App\Models\User;
use App\Services\FinanceHubService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The PDF button of the Income, Expenses and Personal expenses lists.
 */
class ReportListPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private const PAGES = ['income' => 'income.index', 'expenses' => 'expenses.index', 'personal' => 'personal-expenses.index'];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->sync([Role::where('name', 'User')->sole()->id]);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function add(string $list, string $name, float $amount, array $values = []): Income|Expense|PersonalExpense
    {
        $values = ['user_id' => $this->user->id, 'date' => '2026-12-18', 'payment_method' => 'UPI', 'description' => $name, 'amount' => $amount, ...$values];

        return match ($list) {
            'income' => Income::create(['source' => 'Salary', ...$values]),
            'expenses' => Expense::create($values),
            'personal' => PersonalExpense::create(['done_by' => 'Me', ...$values]),
        };
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function sheet(string $list, array $query = []): TestResponse
    {
        return $this->get(route('reports.list', ['list' => $list, ...$query]))->assertOk();
    }

    /**
     * @return array{0: list<string>, 1: float}
     */
    private function on(TestResponse $sheet, string $list): array
    {
        $section = $sheet->viewData('money')[$list];

        return [$section['rows']->pluck('name')->sort()->values()->all(), $section['total']];
    }

    public function test_the_button_takes_the_filters_along_and_back_returns_to_them(): void
    {
        foreach (self::PAGES as $list => $page) {
            $query = ['period' => 'month', 'search' => 'lunch & tea', 'payment_method' => 'UPI'];

            $this->get(route($page, [...$query, 'page' => 2]))->assertOk()->assertSee('href="'.e(route('reports.list', ['list' => $list, ...$query])).'"', false);
            $this->sheet($list, $query)->assertSee('href="'.e(route($page, $query)).'"', false)->assertSee('Filters used: Payment method: UPI · Search: lunch & tea');
        }
        $this->get(route('todos.index'))->assertOk()->assertDontSee('PDF of this list');
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>, 3: string}>
     */
    public static function filters(): array
    {
        return [
            'income by source' => ['income', ['source' => 'freelance'], ['Website'], 'Source: freelance'],
            'income tab' => ['income', ['by' => 'source', 'tab' => 'salary'], ['December salary'], 'Source: Salary'],
            'income method tab' => ['income', ['tab' => 'cash'], ['Website'], 'Payment method: Cash'],
            'income closed' => ['income', ['status' => 'closed'], ['Website'], 'Only: closed'],
            'income search' => ['income', ['search' => 'WEBSITE'], ['Website'], 'Search: WEBSITE'],
            'expense category with its subcategories' => ['expenses', ['category_id' => 'food'], ['Lunch', 'Snack'], 'Category: Food'],
            'expense subcategory' => ['expenses', ['category_id' => 'snacks'], ['Snack'], 'Category: Food → Snacks'],
            'expense without category' => ['expenses', ['category_id' => 'none', 'include_closed' => 1], ['Petrol'], 'Category: No category'],
            'expenses settled' => ['expenses', ['closure' => 'closed'], ['Petrol'], 'Only: settled'],
            'expenses unlogged and open' => ['expenses', ['unlogged_only' => 1, 'closure' => 'open'], ['Lunch'], 'Only: unlogged, open'],
            'expenses archived' => ['expenses', ['status' => 'archived'], ['Old one'], 'Only: archived'],
            'expenses voluntary' => ['expenses', ['voluntary_only' => 1], ['A gift'], 'Only: voluntary'],
            'personal done by' => ['personal', ['done_by' => 'Mother'], ['Medicine'], 'Done by: Mother'],
            'personal done to' => ['personal', ['done_to' => 'Father', 'payment_method' => 'UPI'], ['Shirt'], 'Payment method: UPI · Done to: Father'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $names
     */
    #[DataProvider('filters')]
    public function test_it_has_what_the_list_shows_and_names_the_filter(string $list, array $query, array $names, string $words): void
    {
        $food = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Food', 'color' => '#f97316']);
        $snacks = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);
        $this->add('income', 'December salary', 5000);
        $this->add('income', 'Website', 900, ['source' => 'Freelance', 'payment_method' => 'Cash'])->forceFill(['closed_at' => now()])->save();
        $this->add('expenses', 'Lunch', 40, ['category_id' => $food->id, 'is_unlogged' => true]);
        $this->add('expenses', 'Snack', 20, ['category_id' => $snacks->id]);
        $this->add('expenses', 'Petrol', 300, ['is_closed' => true]);
        $this->add('expenses', 'A gift', 500, ['is_voluntary' => true, 'category_id' => $food->id]);
        $this->add('expenses', 'Old one', 70, ['is_archived' => true]);
        $this->add('personal', 'Medicine', 250, ['done_by' => 'Mother']);
        $this->add('personal', 'Shirt', 800, ['done_to' => 'Father']);
        $query = array_map(fn (mixed $value): mixed => ['food' => $food->id, 'snacks' => $snacks->id][$value] ?? $value, $query);

        $sheet = $this->sheet($list, $query)->assertSee('Filters used: '.$words);

        $this->assertSame($names, $this->on($sheet, $list)[0]);
        $listed = $this->get(route(self::PAGES[$list], $query))->assertOk()->viewData($list === 'income' ? 'incomes' : 'expenses')->pluck('description');
        $this->assertSame([], array_values(array_diff($names, $listed->all())));
    }

    public function test_without_a_filter_the_totals_are_those_of_the_finance_hub_and_the_rest_is_named(): void
    {
        $bill = $this->add('expenses', 'Shopping', 100, ['gst_amount' => 5]);
        $this->add('expenses', 'Soap', 30, ['parent_id' => $bill->id]);
        $this->add('expenses', 'A gift', 500, ['is_voluntary' => true]);
        $this->add('personal', 'Medicine', 250);
        $this->add('personal', 'A toy', 60, ['is_voluntary' => true]);
        $this->add('income', 'December salary', 5000);
        $hub = fn (string $view): float => app(FinanceHubService::class)->month($this->user->id, $view, Carbon::parse('2026-12-01'))['total'];

        $expenses = $this->sheet('expenses', ['period' => 'month'])->assertSeeInOrder(['Expenses report, December 2026', 'No filter, only the dates.', '2 entries of ₹530 in the list are not counted: part of another expense, or voluntary.', 'Totals by category', 'Every entry', 'Shopping']);
        $personal = $this->sheet('personal', ['period' => 'month'])->assertSee('1 entry of ₹60 in the list is not counted: voluntary.');
        $income = $this->sheet('income', ['period' => 'month'])->assertSeeInOrder(['Income report, December 2026', 'By source', 'Money left, day by day', 'Tallied with expenses', 'Every entry'])->assertDontSee('not counted');

        $this->assertSame([['Shopping'], 105.0], $this->on($expenses, 'expenses'));
        $this->assertSame([['Medicine'], 250.0], $this->on($personal, 'personal'));
        $this->assertSame([['December salary'], 5000.0], $this->on($income, 'income'));
        $this->assertSame([105.0, 250.0], [$hub('normal'), $hub('personal')]);
    }

    public function test_money_left_is_only_there_with_all_income(): void
    {
        $this->add('income', 'December salary', 5000);

        $this->sheet('income', ['source' => 'Salary', 'period' => 'month'])->assertSee('By source')->assertDontSee('Money left, day by day');
    }

    public function test_nothing_found(): void
    {
        foreach (array_keys(self::PAGES) as $list) {
            $this->sheet($list, ['search' => 'nothing like this'])->assertSee('Nothing was found with these filters.')->assertDontSee('Every entry');
        }
    }

    public function test_nobody_sees_entries_or_names_of_another_person(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $category = ExpenseCategory::create(['user_id' => $other->id, 'name' => 'Their secret', 'color' => '#f97316']);
        foreach (array_keys(self::PAGES) as $list) {
            $this->add($list, 'Not mine', 10, ['user_id' => $other->id]);

            $this->sheet($list)->assertDontSee('Not mine');
        }

        $this->sheet('expenses', ['category_id' => $category->id])->assertSee('Category: Unknown')->assertDontSee('Their secret');
    }

    public function test_only_lists_the_person_may_open(): void
    {
        foreach (['income.view', 'personal-expenses.view'] as $permission) {
            DB::table('permission_user')->insert(['user_id' => $this->user->id, 'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'), 'others' => false, 'allowed' => false]);
        }

        $this->sheet('expenses');
        $this->get(route('reports.list', 'income'))->assertForbidden();
        $this->get(route('reports.list', 'personal'))->assertForbidden();
        $this->get('/reports/pdf/limits')->assertNotFound();
    }
}
