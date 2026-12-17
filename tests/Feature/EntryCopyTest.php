<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Duplicate (?from=) and Add again (?recurring=) open the Add form filled in; nothing is saved by opening it.
 */
class EntryCopyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->category = ExpenseCategory::create(['name' => 'Bills', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    public function test_duplicate_fills_the_form_without_receipt_split_or_settled(): void
    {
        $expense = Expense::create([
            'user_id' => $this->user->id, 'category_id' => $this->category->id, 'amount' => 500, 'gst_amount' => 90, 'date' => '2026-11-05', 'time' => '09:15',
            'description' => 'Broadband bill', 'payment_method' => 'UPI', 'notes' => "Fibre plan\nTotal bill: ₹590.00 (You paid: ₹590.00)", 'receipt_image' => 'receipts/x.jpg',
            'change_received' => 10, 'change_method' => 'Cash', 'is_closed' => true, 'amount_change_note' => 'Old reason',
        ]);

        $values = $this->get(route('expenses.create', ['from' => $expense->id]))->assertOk()->viewData('copiedValues');

        $this->assertSame('500.00', (string) $values['amount']);
        $this->assertSame('90.00', $values['gst_amount']);
        $this->assertSame('Fibre plan', $values['notes']);
        $this->assertTrue($values['select_description']);
        foreach (['date', 'time', 'receipt_image', 'change_received', 'payers', 'is_closed', 'amount_change_note'] as $left) {
            $this->assertArrayNotHasKey($left, $values);
        }
        $this->assertSame(1, Expense::query()->count());
    }

    public function test_duplicate_a_family_expense(): void
    {
        $category = PersonalExpenseCategory::create(['name' => 'Home', 'user_id' => $this->user->id]);
        $expense = PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $category->id, 'amount' => 300, 'gst_amount' => 0, 'date' => '2026-11-05', 'description' => 'Medicines', 'payment_method' => 'Cash', 'done_by' => 'Dad', 'done_to' => 'Mom']);

        $values = $this->get(route('personal-expenses.create', ['from' => $expense->id]))->assertOk()->viewData('copiedValues');
        $this->assertSame(['Dad', 'Mom', 'Cash', null], [$values['done_by'], $values['done_to'], $values['payment_method'], $values['gst_amount']]);
        $this->get(route('personal-expenses.index'))->assertSee(route('personal-expenses.create', ['from' => $expense->id]), false);
    }

    public function test_duplicate_an_income(): void
    {
        $income = Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'source' => 'Salary', 'description' => 'Office pay', 'date' => '2026-11-30', 'time' => '09:00', 'payment_method' => 'UPI', 'tally_mode' => 'tally_future']);

        $this->get(route('income.create', ['from' => $income->id]))->assertOk()
            ->assertSee('value="Office pay"', false)->assertSee('value="5000.00"', false)->assertSee('value="2026-12-16"', false)
            ->assertSee('name="tally_mode" value="tally_future"', false)->assertDontSee('name="_method" value="PUT"', false);
        $this->get(route('income.index'))->assertOk()->assertSee(route('income.create', ['from' => $income->id]), false)->assertSee('Recurring');
        $this->assertSame(1, Income::query()->count());
    }

    public function test_add_again_moves_the_month_in_the_description(): void
    {
        $mark = RecurringMark::factory()->for($this->user)->create(['name' => 'Rent']);
        Expense::create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'amount' => 8000, 'gst_amount' => 0, 'date' => '2026-11-05', 'description' => 'Rent, November', 'payment_method' => 'UPI']);

        $values = $this->get(route('expenses.create', ['recurring' => $mark->id]))->assertOk()->viewData('copiedValues');
        $this->assertSame('Rent, December', $values['description']);
        $this->assertSame('8000.00', (string) $values['amount']);
    }

    public function test_add_again_before_the_first_entry_uses_the_usual_amount(): void
    {
        $mark = RecurringMark::factory()->for($this->user)->create(['name' => 'Car insurance', 'usual_amount' => 8000, 'category_id' => $this->category->id]);
        $values = $this->get(route('expenses.create', ['recurring' => $mark->id]))->assertOk()->viewData('copiedValues');
        $this->assertSame(['8000.00', 'Car insurance', $this->category->id], [(string) $values['amount'], $values['description'], $values['category_id']]);

        $income = RecurringMark::factory()->for($this->user)->create(['name' => 'Bonus', 'book' => 'income', 'usual_amount' => 900]);
        $this->get(route('income.create', ['recurring' => $income->id]))->assertOk()->assertSee('value="Bonus"', false);
        $this->get(route('expenses.create', ['recurring' => $income->id]))->assertNotFound();
    }
}
