<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\CategoryMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategoryMergeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin'])->id]);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function category(string $name, ?ExpenseCategory $parent = null, array $extra = []): ExpenseCategory
    {
        return ExpenseCategory::create(['user_id' => $this->user->id, 'name' => $name, 'parent_id' => $parent?->id, 'color' => '#22c55e', ...$extra]);
    }

    private function expense(ExpenseCategory $category, float $amount, ?User $user = null): Expense
    {
        return Expense::query()->create([
            'user_id' => ($user ?? $this->user)->id, 'category_id' => $category->id, 'amount' => $amount, 'date' => '2026-11-10',
            'description' => $category->name.' item', 'payment_method' => 'Cash',
        ]);
    }

    private function merge(ExpenseCategory $source, ExpenseCategory $target, ?string $name = null): TestResponse
    {
        return $this->post(route('categories.merge', ['type' => 'expense', 'id' => $source->id]), ['target_id' => $target->id, 'name' => $name]);
    }

    private function bringBack(ExpenseCategory $category): TestResponse
    {
        return $this->post(route('categories.bring-back', ['type' => 'expense', 'id' => $category->id]));
    }

    public function test_merging_two_subcategories_moves_expenses_and_the_tabs_follow(): void
    {
        $food = $this->category('Meals');
        $chaat = $this->category('Chaat', $food);
        $chips = $this->category('Chips', $food);
        $kept = $this->expense($chaat, 30);
        $moved = $this->expense($chips, 20);
        $trashed = $this->expense($chips, 5);
        $trashed->delete();

        $this->getJson(route('categories.merge.preview', ['type' => 'expense', 'id' => $chips->id, 'target_id' => $chaat->id]))
            ->assertOk()
            ->assertJsonPath('expense_count', 1)
            ->assertJsonPath('target', 'Meals → Chaat');

        $this->merge($chips, $chaat)->assertSessionHas('category_merge_undo');

        $this->assertSame($chaat->id, $kept->fresh()->category_id);
        $this->assertSame($chaat->id, $moved->fresh()->category_id);
        $this->assertSame($chaat->id, Expense::withTrashed()->find($trashed->id)->category_id);
        $this->assertTrue($chips->fresh()->is_archived);

        $this->get(route('expenses.index', ['category_id' => $chaat->id, 'month' => '2026-11']))
            ->assertOk()
            ->assertSee('Chaat item')
            ->assertSee('Chips item')
            ->assertDontSee('category_id='.$chips->id.'"', false);

        $this->get(route('settings.index'))->assertOk()->assertSeeText('Merged (1)')->assertSeeText('Bring back');
    }

    public function test_the_merged_category_can_get_either_name_and_bring_back_restores_both(): void
    {
        $me = $this->category('Me');
        $own = $this->category('Own');
        $this->category('Taken');
        $fromMe = $this->expense($me, 10);
        $fromOwn = $this->expense($own, 15);

        $this->merge($own, $me, 'Taken')->assertSessionHasErrors('name');
        $this->assertFalse((bool) $own->fresh()->is_archived);

        $this->merge($own, $me, 'Own')->assertSessionHas('success');
        $this->assertSame('Own', $me->fresh()->name);

        $later = $this->expense($me, 99);
        $this->bringBack($own)->assertSessionHas('success');

        $this->assertSame('Me', $me->fresh()->name);
        $this->assertFalse($own->fresh()->is_archived);
        $this->assertNull($own->fresh()->merged_into_id);
        $this->assertSame($own->id, $fromOwn->fresh()->category_id);
        $this->assertSame($me->id, $fromMe->fresh()->category_id);
        $this->assertSame($me->id, $later->fresh()->category_id);
        $this->bringBack($own)->assertSessionHas('error');
    }

    public function test_expenses_changed_after_the_merge_stay_where_the_user_put_them(): void
    {
        $chaat = $this->category('Chaat');
        $chips = $this->category('Chips');
        $power = $this->category('Power');
        $expense = $this->expense($chips, 20);

        $this->merge($chips, $chaat);
        $expense->fresh()->update(['category_id' => $power->id]);
        $this->bringBack($chips);

        $this->assertSame($power->id, $expense->fresh()->category_id);
    }

    public function test_subcategories_move_to_the_targets_main_category_and_come_back(): void
    {
        $vehicle = $this->category('Vehicle');
        $scooty = $this->category('Scooty', $vehicle);
        $bike = $this->category('Bike');
        $service = $this->category('Bike service', $bike);

        $this->merge($bike, $scooty);
        $this->assertSame($vehicle->id, $service->fresh()->parent_id);

        $this->bringBack($bike);
        $this->assertSame($bike->id, $service->fresh()->parent_id);
    }

    public function test_a_chain_of_merges_files_new_expenses_in_the_last_one_and_can_be_unpicked(): void
    {
        $first = $this->category('First');
        $second = $this->category('Second');
        $third = $this->category('Third');
        $expense = $this->expense($first, 20);
        $this->merge($first, $second);
        $this->merge($second, $third);

        $this->assertSame($third->id, $expense->fresh()->category_id);
        $this->assertSame($third->id, $this->expense($first->fresh(), 5)->category_id);

        $this->bringBack($first);
        $this->assertSame($first->id, $expense->fresh()->category_id);
        $this->bringBack($second);
        $this->assertSame($first->id, $expense->fresh()->category_id);
    }

    public function test_an_old_statement_by_category_keeps_its_items(): void
    {
        $chaat = $this->category('Chaat');
        $chips = $this->category('Chips');
        $this->expense($chaat, 30);
        $this->expense($chips, 20);
        $statement = ExpenseStatement::create([
            'user_id' => $this->user->id, 'title' => 'Old', 'type' => 'normal', 'period_type' => 'custom',
            'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'category_ids' => [$chaat->id], 'total_amount' => 30,
        ]);

        $this->merge($chips, $chaat);

        $this->get(route('statements.show', $statement))->assertOk()->assertSee('Chaat item')->assertDontSee('Chips item');
    }

    public function test_personal_categories_merge_too(): void
    {
        $snacks = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Chaat']);
        $mine = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'My Chaat']);
        $expense = PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $mine->id, 'amount' => 8, 'date' => '2026-11-10', 'description' => 'Puff', 'payment_method' => 'Cash']);

        $this->post(route('categories.merge', ['type' => 'personal', 'id' => $mine->id]), ['target_id' => $snacks->id])->assertSessionHas('success');

        $this->assertSame($snacks->id, $expense->fresh()->category_id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedMerges(): array
    {
        return ['itself' => ['self'], 'own subcategory' => ['child'], 'voluntary' => ['voluntary'], 'archived' => ['archived'], 'someone else' => ['foreign']];
    }

    #[DataProvider('refusedMerges')]
    public function test_merges_that_make_no_sense_are_refused(string $case): void
    {
        $source = $this->category('Source');
        $target = match ($case) {
            'self' => $source,
            'child' => $this->category('Child', $source),
            'voluntary' => $this->category('Giving', null, ['is_voluntary' => true]),
            'archived' => $this->category('Old', null, ['is_archived' => true]),
            'foreign' => ExpenseCategory::create(['user_id' => User::factory()->create()->id, 'name' => 'Theirs']),
        };

        $this->merge($source, $target)->assertSessionHas('error');
        $this->assertFalse((bool) $source->fresh()->is_archived);
    }

    public function test_a_shared_category_other_people_use_cannot_go_into_a_private_one(): void
    {
        $shared = ExpenseCategory::create(['user_id' => null, 'name' => 'Shared one']);
        $this->expense($shared, 10, User::factory()->create());

        $this->assertNotNull(app(CategoryMergeService::class)->mergeError($shared, $this->category('Mine'), $this->user->id));
    }

    public function test_only_the_owner_can_merge_or_bring_back(): void
    {
        $source = $this->category('Source');
        $target = $this->category('Target');
        $this->actingAs(User::factory()->create());

        $this->merge($source, $target)->assertForbidden();
        $this->bringBack($source)->assertForbidden();
    }

    public function test_a_merged_category_is_protected_from_unarchive_delete_and_a_second_copy(): void
    {
        $source = $this->category('Source');
        $target = $this->category('Target');
        $this->merge($source, $target);

        $this->post(route('categories.archive', ['type' => 'expense', 'id' => $source->id]))->assertSessionHas('error');
        $this->delete(route('categories.expense.destroy', $target))->assertSessionHas('error');
        $this->assertModelExists($target);
        $this->post(route('categories.expense.store'), ['name' => 'Source'])
            ->assertSessionHasErrors(['name' => "'Source' was merged into 'Target'. Bring it back from the Merged list."]);
    }

    public function test_settings_shows_the_rules(): void
    {
        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('data-open-rules', false)
            ->assertSeeText('Rules for a tidy category list');
    }
}
