<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseStatement;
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
        foreach (range(1, 17) as $day) {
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
            'total_amount' => 270,
        ]);

        $html = $this->actingAs($user)->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSeeInOrder([
                'December 2026 (till 06 Dec)', 'page 1 of 3', 'Page &amp; month total · December 2026 (till 06 Dec) (1 item)', '₹100.00',
                'November 2026', 'page 2 of 3', 'Page 2 total (15 items)', '₹150.00',
                'November 2026', 'page 3 of 3', 'Page 3 total (2 items)', '₹20.00',
                'Month total · November 2026 (17 items)', '₹170.00',
                'Statement total (18 items)', '₹270.00',
                'Month-wise totals', 'December 2026 (till 06 Dec)', 'November 2026', 'Statement total', '₹270.00',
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
}
