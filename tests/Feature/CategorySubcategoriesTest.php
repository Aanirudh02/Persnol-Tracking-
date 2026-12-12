<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\CategoryTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategorySubcategoriesTest extends TestCase
{
    use RefreshDatabase;

    private function expense(User $user, ExpenseCategory $category, float $amount, string $date = '2026-11-10'): Expense
    {
        return Expense::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => $amount,
            'date' => $date,
            'description' => $category->name.' item',
            'payment_method' => 'Cash',
        ]);
    }

    public function test_a_subcategory_can_be_added_under_a_main_category(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);

        $this->actingAs($user)
            ->post(route('categories.expense.store'), ['name' => 'Chaat', 'parent_id' => $food->id])
            ->assertSessionHas('success');

        $snacks = ExpenseCategory::where('name', 'Chaat')->firstOrFail();
        $this->assertSame($food->id, $snacks->parent_id);
        $this->assertSame('Food → Chaat', $snacks->label);

        // Only one level: nothing can be added under a subcategory.
        $this->actingAs($user)
            ->post(route('categories.expense.store'), ['name' => 'Chips', 'parent_id' => $snacks->id])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_moving_a_category_brings_its_subcategories_along_and_keeps_expenses_untouched(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);
        $sweets = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Sweets', 'parent_id' => $food->id]);
        $personal = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Personal']);
        $snackExpense = $this->expense($user, $snacks, 40);

        $preview = $this->actingAs($user)
            ->getJson(route('categories.move.preview', ['type' => 'expense', 'id' => $food->id, 'parent_id' => $personal->id]))
            ->assertOk()
            ->json();
        $this->assertSame(['Food', 'Snacks', 'Sweets'], $preview['moved_names']);
        $this->assertSame(1, $preview['expense_count']);
        $this->assertEquals(40, $preview['expense_total']);

        $this->actingAs($user)
            ->post(route('categories.move', ['type' => 'expense', 'id' => $food->id]), ['parent_id' => $personal->id])
            ->assertSessionHas('success')
            ->assertSessionHas('category_move_undo');

        $this->assertSame($personal->id, $food->fresh()->parent_id);
        $this->assertSame($personal->id, $snacks->fresh()->parent_id);
        $this->assertSame($personal->id, $sweets->fresh()->parent_id);
        $this->assertSame($snacks->id, $snackExpense->fresh()->category_id);
        $this->assertSame('Personal', $snackExpense->fresh()->category->mainName());
    }

    public function test_a_move_can_be_undone_once(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);
        $personal = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Personal']);

        $this->actingAs($user)->post(route('categories.move', ['type' => 'expense', 'id' => $food->id]), ['parent_id' => $personal->id]);
        $log = AuditLog::where('module', 'expense_category')->where('action', 'move')->firstOrFail();

        $this->actingAs($user)
            ->post(route('categories.move.undo', ['type' => 'expense', 'auditLog' => $log->id]))
            ->assertSessionHas('success');

        $this->assertNull($food->fresh()->parent_id);
        $this->assertSame($food->id, $snacks->fresh()->parent_id);

        $this->actingAs($user)
            ->post(route('categories.move.undo', ['type' => 'expense', 'auditLog' => $log->id]))
            ->assertSessionHas('error');
    }

    public function test_invalid_moves_are_refused(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);
        $bills = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Bills']);
        $voluntary = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Voluntary', 'is_voluntary' => true]);
        $foreign = ExpenseCategory::create(['user_id' => $otherUser->id, 'name' => 'Theirs']);

        // Under itself, under a subcategory, voluntary on either side, someone else's category.
        foreach ([[$food, $food], [$bills, $snacks], [$voluntary, $bills], [$bills, $voluntary], [$bills, $foreign]] as [$category, $parent]) {
            $this->actingAs($user)
                ->post(route('categories.move', ['type' => 'expense', 'id' => $category->id]), ['parent_id' => $parent->id])
                ->assertSessionHas('error');
        }

        $this->actingAs($otherUser)
            ->post(route('categories.move', ['type' => 'expense', 'id' => $bills->id]), ['parent_id' => $foreign->id])
            ->assertForbidden();

        $this->assertNull($bills->fresh()->parent_id);
        $this->assertNull($voluntary->fresh()->parent_id);
    }

    public function test_a_subcategory_can_be_made_a_main_category_again(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);

        $this->actingAs($user)
            ->post(route('categories.move', ['type' => 'expense', 'id' => $snacks->id]), ['parent_id' => null])
            ->assertSessionHas('success');

        $this->assertNull($snacks->fresh()->parent_id);
    }

    public function test_a_category_with_subcategories_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);

        $this->actingAs($user)
            ->delete(route('categories.expense.destroy', $food))
            ->assertSessionHas('error');
        $this->assertModelExists($food);
    }

    public function test_personal_categories_move_the_same_way_and_me_stays_main(): void
    {
        $user = User::factory()->create();
        $family = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
        $medicines = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Medicines']);
        $me = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Me']);

        $this->actingAs($user)
            ->post(route('categories.move', ['type' => 'personal', 'id' => $medicines->id]), ['parent_id' => $family->id])
            ->assertSessionHas('success');
        $this->assertSame($family->id, $medicines->fresh()->parent_id);

        $this->actingAs($user)
            ->post(route('categories.move', ['type' => 'personal', 'id' => $me->id]), ['parent_id' => $family->id])
            ->assertSessionHas('error');
        $this->assertNull($me->fresh()->parent_id);
    }

    public function test_filtering_by_a_main_category_includes_its_subcategories(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $food->id]);
        $bills = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Bills']);
        $this->expense($user, $food, 100)->update(['description' => 'Lunch on food']);
        $this->expense($user, $snacks, 30)->update(['description' => 'Samosa snack']);
        $this->expense($user, $bills, 500)->update(['description' => 'Power bill']);

        $this->actingAs($user)
            ->get(route('expenses.index', ['category_id' => $food->id, 'month' => '2026-11']))
            ->assertOk()
            ->assertSee('Lunch on food')
            ->assertSee('Samosa snack')
            ->assertDontSee('Power bill');

        $family = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
        $medicines = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Medicines', 'parent_id' => $family->id]);
        PersonalExpense::query()->create(['user_id' => $user->id, 'category_id' => $medicines->id, 'amount' => 80, 'date' => '2026-11-10', 'description' => 'Tablets for mom', 'payment_method' => 'Cash']);

        $this->actingAs($user)
            ->get(route('personal-expenses.index', ['category_id' => $family->id]))
            ->assertOk()
            ->assertSee('Tablets for mom');
    }

    public function test_statement_keeps_its_items_after_a_move_and_groups_by_main_category(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks']);
        $health = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Health']);
        $this->expense($user, $food, 100);
        $this->expense($user, $snacks, 30);

        $this->actingAs($user)->post(route('statements.store'), [
            'type' => 'normal',
            'period_type' => 'custom',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'category_ids' => [$snacks->id],
        ]);
        $statement = ExpenseStatement::firstOrFail();
        $this->assertEquals(30, $statement->total_amount);

        $this->actingAs($user)->post(route('categories.move', ['type' => 'expense', 'id' => $snacks->id]), ['parent_id' => $health->id]);

        $this->actingAs($user)
            ->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Health')
            ->assertSee('Snacks');
        $this->assertEquals(30, $statement->fresh()->total_amount);

        // A new statement for a main category includes its subcategories.
        $this->actingAs($user)->post(route('statements.store'), [
            'type' => 'normal',
            'period_type' => 'custom',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'category_ids' => [$health->id],
        ]);
        $this->assertEquals(30, ExpenseStatement::latest('id')->firstOrFail()->total_amount);
    }

    public function test_add_and_edit_expense_accept_a_subcategory_or_just_the_main_category(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College']);
        $xerox = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Xerox', 'parent_id' => $college->id]);

        $this->actingAs($user)
            ->get(route('expenses.create'))
            ->assertOk()
            ->assertSee('data-category-picker', false)
            ->assertSee('data-parent-id="'.$college->id.'"', false);

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $xerox->id, 'amount' => 20, 'description' => 'Notes xerox', 'payment_method' => 'Cash', 'date' => '2026-11-10',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $college->id, 'amount' => 270, 'description' => 'Notes', 'payment_method' => 'Cash', 'date' => '2026-11-10',
        ])->assertSessionHasNoErrors();

        $withSub = Expense::where('description', 'Notes xerox')->firstOrFail();
        $mainOnly = Expense::where('description', 'Notes')->firstOrFail();
        $this->assertSame($xerox->id, $withSub->category_id);
        $this->assertSame($college->id, $mainOnly->category_id);
        $this->assertSame('College → Xerox', $withSub->category->label);
        $this->assertSame('College', $mainOnly->category->label);

        $this->actingAs($user)
            ->get(route('expenses.edit', $withSub))
            ->assertOk()
            ->assertSee('value="'.$xerox->id.'"', false)
            ->assertSee('selected>— Xerox', false);
    }

    public function test_edit_keeps_an_archived_category_in_the_list(): void
    {
        $user = User::factory()->create();
        $old = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Old Bucket', 'is_archived' => true]);
        $expense = $this->expense($user, $old, 50);

        $this->actingAs($user)
            ->get(route('expenses.edit', $expense))
            ->assertOk()
            ->assertSee('selected>Old Bucket', false);
    }

    public function test_personal_expense_accepts_a_subcategory(): void
    {
        $user = User::factory()->create();
        $family = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);
        $medicines = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Medicines', 'parent_id' => $family->id]);

        $this->actingAs($user)
            ->get(route('personal-expenses.index'))
            ->assertOk()
            ->assertSee('data-parent-id="'.$family->id.'"', false);

        $this->actingAs($user)->post(route('personal-expenses.store'), [
            'category_id' => $medicines->id, 'amount' => 120, 'date' => '2026-11-10', 'description' => 'BP tablets', 'payment_method' => 'Cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame($medicines->id, PersonalExpense::where('description', 'BP tablets')->value('category_id'));
    }

    public function test_other_picked_as_a_subcategory_adds_the_typed_name_under_the_same_main_category(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College']);
        $other = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Other', 'parent_id' => $college->id]);

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $other->id, 'amount' => 15, 'description' => 'Lab coat wash', 'payment_method' => 'Cash', 'date' => '2026-11-10',
            '_other' => [['field' => 'category_id', 'value' => 'Lab']],
        ])->assertSessionHasNoErrors();

        $lab = ExpenseCategory::where('name', 'Lab')->firstOrFail();
        $this->assertSame($college->id, $lab->parent_id);
        $this->assertSame($lab->id, Expense::where('description', 'Lab coat wash')->value('category_id'));
    }

    public function test_settings_shows_the_tree_and_bulk_entry_lists_subcategories(): void
    {
        $user = User::factory()->create();
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin'])->id]);
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Meals']);
        ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Chaat', 'parent_id' => $food->id]);

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('openMoveCategoryModal', false)
            ->assertSee('data-drop-main="'.$food->id.'"', false)
            ->assertSeeText('Meals')
            ->assertSeeText('Chaat');

        $this->actingAs($user)
            ->get(route('bulk-entry.create'))
            ->assertOk()
            ->assertSee('— Chaat');
    }

    public function test_breakdown_shows_main_category_items_beside_its_subcategories(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College']);
        $xerox = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Xerox', 'parent_id' => $college->id]);
        $items = collect([$this->expense($user, $college, 270), $this->expense($user, $xerox, 20)])->each->load('category.parent');

        $breakdown = app(CategoryTreeService::class)->breakdown($items, 290, fn ($item): float => $item->totalAmount());

        $this->assertSame(['College'], $breakdown->keys()->all());
        $this->assertEquals(290, $breakdown['College']['total']);
        $this->assertEquals(270, $breakdown['College']['subcategories']['College itself']['total']);
        $this->assertEquals(20, $breakdown['College']['subcategories']['Xerox']['total']);
    }

    public function test_an_older_statement_without_saved_items_keeps_its_exact_categories_after_a_move(): void
    {
        $user = User::factory()->create();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Meals']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Chaat']);
        $this->expense($user, $food, 100)->update(['description' => 'Meals lunch']);
        $this->expense($user, $snacks, 30)->update(['description' => 'Chaat evening']);
        $statement = ExpenseStatement::create([
            'user_id' => $user->id, 'title' => 'Old meals statement', 'type' => 'normal', 'period_type' => 'custom',
            'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'category_ids' => [$food->id], 'total_amount' => 100,
        ]);

        $this->actingAs($user)->post(route('categories.move', ['type' => 'expense', 'id' => $snacks->id]), ['parent_id' => $food->id]);

        $this->actingAs($user)
            ->get(route('statements.show', $statement))
            ->assertOk()
            ->assertSee('Meals lunch')
            ->assertDontSee('Chaat evening');
    }
}
