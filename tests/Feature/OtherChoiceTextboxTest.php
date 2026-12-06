<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\Income;
use App\Models\LookupOption;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OtherChoiceTextboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_typed_category_after_other_is_used_and_added_to_the_category_list(): void
    {
        $user = User::factory()->create();
        $otherCategory = ExpenseCategory::create(['user_id' => null, 'name' => 'Other']);

        $this->actingAs($user)->post(route('expenses.store'), [
            'amount' => 120,
            'date' => '2026-12-06',
            'description' => 'Tablets',
            'payment_method' => 'Cash',
            'category_id' => $otherCategory->id,
            '_other' => [['field' => 'category_id', 'value' => '  Medicine ']],
        ])->assertSessionHasNoErrors();

        $medicine = ExpenseCategory::query()->where('name', 'Medicine')->firstOrFail();
        $this->assertSame($user->id, $medicine->user_id);
        $this->assertSame($medicine->id, Expense::query()->where('description', 'Tablets')->value('category_id'));
    }

    public function test_typed_category_reuses_an_existing_category_with_the_same_name(): void
    {
        $user = User::factory()->create();
        $otherCategory = ExpenseCategory::create(['user_id' => null, 'name' => 'Other']);
        $existing = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Medicine']);

        $this->actingAs($user)->post(route('expenses.store'), [
            'amount' => 50,
            'date' => '2026-12-06',
            'description' => 'Syrup',
            'payment_method' => 'Cash',
            'category_id' => $otherCategory->id,
            '_other' => [['field' => 'category_id', 'value' => 'medicine']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, ExpenseCategory::query()->whereRaw('LOWER(name) = ?', ['medicine'])->count());
        $this->assertSame($existing->id, Expense::query()->where('description', 'Syrup')->value('category_id'));
    }

    public function test_empty_box_keeps_other(): void
    {
        $user = User::factory()->create();
        $otherCategory = ExpenseCategory::create(['user_id' => null, 'name' => 'Other']);

        $this->actingAs($user)->post(route('expenses.store'), [
            'amount' => 10,
            'date' => '2026-12-06',
            'description' => 'Skipped',
            'payment_method' => 'Cash',
            'category_id' => $otherCategory->id,
            '_other' => [['field' => 'category_id', 'value' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertSame($otherCategory->id, Expense::query()->where('description', 'Skipped')->value('category_id'));
        $this->assertSame(1, ExpenseCategory::query()->where('name', 'Other')->count());
    }

    public function test_typed_payment_method_is_saved_and_added_to_list_only_when_asked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('income.store'), [
            'amount' => 500,
            'source' => 'Other',
            'date' => '2026-12-06',
            'payment_method' => 'Other',
            '_other' => [
                ['field' => 'payment_method', 'value' => 'Paytm Wallet', 'save' => '1'],
                ['field' => 'source', 'value' => 'Gift'],
            ],
        ])->assertSessionHasNoErrors();

        $income = Income::query()->firstOrFail();
        $this->assertSame('Paytm Wallet', $income->payment_method);
        $this->assertSame('Gift', $income->source);
        $this->assertTrue(LookupOption::query()->where(['user_id' => $user->id, 'type' => 'payment_method', 'name' => 'Paytm Wallet'])->exists());
        $this->assertFalse(LookupOption::query()->where(['type' => 'income_source', 'name' => 'Gift'])->exists());
    }

    public function test_leftover_text_is_ignored_when_other_is_no_longer_selected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('income.store'), [
            'amount' => 500,
            'source' => 'Salary',
            'date' => '2026-12-06',
            'payment_method' => 'UPI',
            '_other' => [['field' => 'payment_method', 'value' => 'Paytm Wallet', 'save' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('UPI', Income::query()->value('payment_method'));
        $this->assertFalse(LookupOption::query()->where('name', 'Paytm Wallet')->exists());
    }

    public function test_personal_expense_can_be_done_to_whole_family_or_a_typed_person(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Shopping', 'color' => '#ec4899']);

        $this->actingAs($user)->post(route('personal-expenses.store'), [
            'category_id' => $category->id,
            'amount' => 900,
            'date' => '2026-12-06',
            'description' => 'Diwali sweets',
            'payment_method' => 'Cash',
            'done_to' => 'Family (all)',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('personal-expenses.store'), [
            'category_id' => $category->id,
            'amount' => 300,
            'date' => '2026-12-06',
            'description' => 'Shawl',
            'payment_method' => 'Cash',
            'done_to' => 'Other',
            '_other' => [['field' => 'done_to', 'value' => 'Grandma', 'save' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Family (all)', PersonalExpense::query()->where('description', 'Diwali sweets')->value('done_to'));
        $this->assertSame('Grandma', PersonalExpense::query()->where('description', 'Shawl')->value('done_to'));
        $this->assertTrue(FamilyMember::query()->where(['user_id' => $user->id, 'name' => 'Grandma'])->exists());

        $this->actingAs($user)->get(route('personal-expenses.index', ['done_to' => 'Family (all)']))
            ->assertOk()
            ->assertSee('Diwali sweets')
            ->assertDontSee('Shawl');
    }
}
