<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsCategoryManagerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin'])->id]);

        return $user;
    }

    /**
     * A signed-in user who may open Settings but is not an Admin.
     */
    private function member(): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Member', 'display_name' => 'Member']);
        $role->permissions()->attach(Permission::create(['name' => 'settings.view', 'display_name' => 'View settings', 'module' => 'settings']));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_settings_page_has_every_tab_and_each_classification_list_only_once(): void
    {
        $user = $this->member();

        $response = $this->actingAs($user)->get(route('settings.index'))->assertOk();

        foreach (['profile', 'security', 'categories', 'income', 'payments', 'classifications', 'dashboard', 'reminders', 'lists', 'backup', 'tools'] as $tab) {
            $response->assertSee('data-tab-panel="'.$tab.'"', false);
            $response->assertSee('href="#'.$tab.'"', false);
        }

        $response->assertDontSee('data-tab-panel="users"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'name="type" value="expense_classification"'));
        $response->assertSeeText('Fix old entries');
        $response->assertSeeText('Full data backup');
    }

    public function test_users_and_roles_tab_is_shown_to_admins_only(): void
    {
        $this->actingAs($this->admin())->get(route('settings.index'))
            ->assertOk()
            ->assertSee('data-tab-panel="users"', false)
            ->assertSee('href="#users"', false);
    }

    public function test_category_tree_lists_normal_and_personal_categories_with_their_subcategories(): void
    {
        $user = $this->member();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College', 'color' => '#3b82f6']);
        ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Lab fees', 'parent_id' => $college->id, 'color' => '#3b82f6']);
        PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Tour trips', 'color' => '#06b6d4']);

        $this->actingAs($user)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('data-kind-button="expense"', false)
            ->assertSee('data-kind-button="personal"', false)
            ->assertSeeText('College')
            ->assertSeeText('Lab fees')
            ->assertSeeText('Tour trips');
    }

    public function test_a_subcategory_can_take_its_main_categorys_colour(): void
    {
        $user = User::factory()->create();
        $college = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'College', 'color' => '#3b82f6']);

        $this->actingAs($user)
            ->post(route('categories.expense.store'), ['name' => 'Lab fees', 'parent_id' => $college->id, 'same_as_main' => 1, 'color' => '#ef4444'])
            ->assertSessionHas('success');

        $this->assertSame('#3b82f6', ExpenseCategory::where('name', 'Lab fees')->firstOrFail()->color);
    }

    public function test_a_custom_colour_is_saved_and_a_non_hex_colour_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('categories.expense.store'), ['name' => 'Rent', 'color' => '#12ab9f'])
            ->assertSessionHasNoErrors();
        $this->assertSame('#12ab9f', ExpenseCategory::where('name', 'Rent')->firstOrFail()->color);

        $this->actingAs($user)
            ->post(route('categories.expense.store'), ['name' => 'Bills', 'color' => 'red; background:url(x)'])
            ->assertSessionHasErrors('color');
        $this->assertDatabaseMissing('expense_categories', ['name' => 'Bills']);
    }

    public function test_save_and_add_another_asks_the_page_to_reopen_the_dialog_on_the_same_parent(): void
    {
        $user = User::factory()->create();
        $main = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Family']);

        $this->actingAs($user)
            ->post(route('categories.personal.store'), ['name' => 'Gifts', 'parent_id' => $main->id, 'same_as_main' => 1, 'add_another' => 1])
            ->assertSessionHas('category_add_another', ['type' => 'personal', 'parent_id' => $main->id]);

        $this->actingAs($user)
            ->post(route('categories.personal.store'), ['name' => 'Toys', 'parent_id' => $main->id])
            ->assertSessionMissing('category_add_another');

        $this->assertSame($main->id, PersonalExpenseCategory::where('name', 'Gifts')->firstOrFail()->parent_id);
    }

    public function test_editing_a_subcategory_can_switch_it_to_the_main_colour_or_a_swatch(): void
    {
        $user = User::factory()->create();
        $main = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food', 'color' => '#22c55e']);
        $sub = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Chaat', 'parent_id' => $main->id, 'color' => '#ef4444']);

        $this->actingAs($user)
            ->put(route('categories.expense.update', $sub), ['name' => 'Chaat', 'same_as_main' => 1])
            ->assertSessionHas('success');
        $this->assertSame('#22c55e', $sub->fresh()->color);

        $this->actingAs($user)
            ->put(route('categories.expense.update', $sub), ['name' => 'Chaat', 'color' => '#a855f7'])
            ->assertSessionHas('success');
        $this->assertSame('#a855f7', $sub->fresh()->color);
        $this->assertSame($main->id, $sub->fresh()->parent_id);
    }

    public function test_archiving_a_main_category_archives_its_subcategories_and_keeps_expenses_untouched(): void
    {
        $user = $this->member();
        $main = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $sub = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks', 'parent_id' => $main->id]);
        $expense = Expense::query()->create([
            'user_id' => $user->id, 'category_id' => $sub->id, 'amount' => 40, 'date' => '2026-11-10',
            'description' => 'Chips', 'payment_method' => 'Cash',
        ]);

        $this->actingAs($user)->post(route('categories.archive', ['type' => 'expense', 'id' => $main->id]))->assertSessionHas('success');

        $this->assertTrue($main->fresh()->is_archived);
        $this->assertTrue($sub->fresh()->is_archived);
        $this->assertSame($sub->id, $expense->fresh()->category_id);
        $this->assertEquals(40, $expense->fresh()->amount);

        $this->actingAs($user)->get(route('settings.index'))->assertOk()->assertSeeText('Archived (2)');
        $this->actingAs($user)->post(route('categories.archive', ['type' => 'expense', 'id' => $main->id]));
        $this->assertFalse($main->fresh()->is_archived);
    }

    public function test_personal_categories_can_be_archived_by_their_owner_only(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $main = PersonalExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Family']);
        $sub = PersonalExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Gifts', 'parent_id' => $main->id]);

        $this->actingAs($other)->post(route('categories.archive', ['type' => 'personal', 'id' => $main->id]))->assertForbidden();
        $this->assertFalse($main->fresh()->is_archived);

        $this->actingAs($owner)->post(route('categories.archive', ['type' => 'personal', 'id' => $main->id]))->assertSessionHas('success');
        $this->assertTrue($main->fresh()->is_archived);
        $this->assertTrue($sub->fresh()->is_archived);
    }

    public function test_moving_and_undoing_still_work_and_the_undo_banner_shows_on_the_settings_page(): void
    {
        $user = $this->member();
        $food = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);
        $snacks = ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Snacks']);

        $this->actingAs($user)
            ->getJson(route('categories.move.preview', ['type' => 'expense', 'id' => $snacks->id, 'parent_id' => $food->id]))
            ->assertOk()
            ->assertJsonPath('new_parent', 'Food');

        $this->actingAs($user)
            ->post(route('categories.move', ['type' => 'expense', 'id' => $snacks->id]), ['parent_id' => $food->id])
            ->assertSessionHas('category_move_undo');
        $this->assertSame($food->id, $snacks->fresh()->parent_id);
        $undo = session('category_move_undo');

        $this->actingAs($user)->get(route('settings.index'))->assertSee('Undo this move');

        $this->actingAs($user)->post(route('categories.move.undo', ['type' => $undo['type'], 'auditLog' => $undo['log']]));
        $this->assertNull($snacks->fresh()->parent_id);
    }

    public function test_a_failed_add_reopens_the_dialog_with_the_error_and_what_was_typed(): void
    {
        $user = $this->member();
        ExpenseCategory::create(['user_id' => $user->id, 'name' => 'Food']);

        $this->actingAs($user)->from(route('settings.index'))
            ->post(route('categories.expense.store'), ['name' => 'Food', 'color' => '#ef4444', '_dialog' => 'create', '_type' => 'expense'])
            ->assertRedirect(route('settings.index'));

        $this->actingAs($user)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('The name has already been taken.', false);
    }
}
