<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Add / Edit personal expense are pages (not a pop-up), every form has Cancel,
 * Add expense picks no category for you, and GST is Alt+X (Chrome uses Alt+G for Gemini).
 */
class ExpenseFormPagesTest extends TestCase
{
    use RefreshDatabase;

    private function personalCategory(User $user): PersonalExpenseCategory
    {
        return PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Gifts']);
    }

    public function test_add_expense_starts_with_no_category_and_has_cancel_and_alt_x(): void
    {
        $user = User::factory()->create();
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks']);

        $response = $this->actingAs($user)->get(route('expenses.create'));

        $response->assertOk()
            ->assertSee('data-xf="cancel"', false)
            ->assertSee('href="'.route('expenses.index').'" class="xf-btn big" data-xf="cancel"', false)
            ->assertSee('Include GST <kbd class="xf-alt">Alt+X</kbd>', false)
            ->assertDontSee('<kbd>Alt+G</kbd>', false)
            ->assertDontSee('value="'.$snacks->id.'" selected', false);
        $this->assertStringNotContainsString('"category_id":'.$snacks->id, $response->getContent());
    }

    public function test_personal_list_links_to_the_add_and_edit_pages_instead_of_a_pop_up(): void
    {
        $user = User::factory()->create();
        $expense = PersonalExpense::create([
            'user_id' => $user->id, 'category_id' => $this->personalCategory($user)->id,
            'amount' => 250, 'description' => 'Saree', 'payment_method' => 'UPI', 'date' => now()->toDateString(),
        ]);

        $this->actingAs($user)->get(route('personal-expenses.index'))->assertOk()
            ->assertSee('href="'.route('personal-expenses.create').'"', false)
            ->assertSee('href="'.route('personal-expenses.edit', $expense).'"', false)
            ->assertDontSee('personal-expense-modal', false)
            ->assertDontSee('openEditPersonalModal', false);
    }

    public function test_add_personal_expense_page_saves_and_save_and_add_another_comes_back(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);

        $this->actingAs($user)->get(route('personal-expenses.create'))->assertOk()
            ->assertSee('Record Personal Expense')
            ->assertSee('data-xf="save-another"', false)
            ->assertSee('href="'.route('personal-expenses.index').'" class="xf-btn big" data-xf="cancel"', false);

        $payload = ['category_id' => $category->id, 'amount' => 120, 'description' => 'Flowers', 'payment_method' => 'Cash', 'date' => now()->toDateString(), 'time' => '10:00'];
        $this->actingAs($user)->post(route('personal-expenses.store'), $payload + ['add_another' => '1'])
            ->assertRedirect(route('personal-expenses.create'));
        $this->actingAs($user)->post(route('personal-expenses.store'), $payload + ['add_another' => '0'])
            ->assertRedirect(route('personal-expenses.index'));
        $this->assertSame(2, PersonalExpense::count());
    }

    public function test_edit_personal_expense_page_shows_saved_values_and_updates(): void
    {
        $user = User::factory()->create();
        $category = $this->personalCategory($user);
        $expense = PersonalExpense::create([
            'user_id' => $user->id, 'category_id' => $category->id, 'amount' => 250, 'description' => 'Saree',
            'payment_method' => 'UPI', 'date' => '2026-12-10', 'done_by' => 'Me', 'done_to' => 'Mother',
        ]);

        $this->actingAs($user)->get(route('personal-expenses.edit', $expense))->assertOk()
            ->assertSee('Edit Personal Expense #'.$expense->id)
            ->assertSee('"description":"Saree"', false)
            ->assertSee('"done_to":"Mother"', false)
            ->assertSee('Update expense')
            ->assertSee('href="'.route('personal-expenses.show', $expense).'" class="xf-btn big" data-xf="cancel"', false);

        $this->actingAs($user)->put(route('personal-expenses.update', $expense), [
            'category_id' => $category->id, 'amount' => 300, 'description' => 'Saree', 'payment_method' => 'UPI',
            'date' => '2026-12-10', 'time' => '11:00', 'done_by' => 'Me', 'done_to' => 'Mother',
        ])->assertRedirect(route('personal-expenses.index'));
        $this->assertSame(300.0, (float) $expense->fresh()->amount);
    }

    public function test_someone_elses_personal_expense_cannot_be_opened_for_edit(): void
    {
        $owner = User::factory()->create();
        $expense = PersonalExpense::create([
            'user_id' => $owner->id, 'category_id' => $this->personalCategory($owner)->id,
            'amount' => 50, 'payment_method' => 'Cash', 'date' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->create())->get(route('personal-expenses.edit', $expense))->assertForbidden();
    }

    public function test_bulk_add_and_add_income_have_cancel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('bulk-entry.create'))->assertOk()->assertSee('data-bk="cancel"', false);
        $this->actingAs($user)->get(route('income.create'))->assertOk()->assertSee('href="'.route('income.index').'"', false)->assertSee('Cancel');
    }
}
