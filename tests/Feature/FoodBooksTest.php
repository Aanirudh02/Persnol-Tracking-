<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FoodEntry;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Food & Snacks kept apart for normal and personal.
 */
class FoodBooksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function add(array $changes = []): void
    {
        $this->post(route('food.store'), [
            'items' => [['item_name' => 'Vada pav', 'amount' => 30], ['item_name' => 'Puff', 'amount' => 20]],
            'is_snack' => 1, 'date' => '2026-12-17', 'time' => '18:00', 'expense_mode' => 'separate', 'payment_method' => 'Cash', ...$changes,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_personal_food_makes_a_personal_expense(): void
    {
        $this->add(['book' => 'personal', 'done_by' => 'Grandfather', 'my_part' => 'expense']);

        $expense = PersonalExpense::sole();
        $this->assertEquals(50, $expense->amount);
        $this->assertSame('Grandfather', $expense->done_by);
        $this->assertSame('Snacks', $expense->category->name);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame([$expense->id, $expense->id], FoodEntry::query()->pluck('personal_expense_id')->all());

        // The next one uses the same category
        $this->add(['book' => 'personal', 'done_by' => 'Me', 'my_part' => 'adjustment']);
        $this->assertSame(1, PersonalExpenseCategory::query()->where('name', 'Snacks')->count());
        $this->assertTrue(PersonalExpense::query()->latest('id')->first()->adjusts_register);
    }

    public function test_the_personal_expense_and_its_normal_copy_follow_the_items(): void
    {
        $this->add(['book' => 'personal', 'done_by' => 'Me', 'my_part' => 'expense']);
        [$vada, $puff] = FoodEntry::query()->orderBy('id')->get()->all();

        $this->put(route('food.update', $vada), ['item_name' => 'Vada pav', 'amount' => 40, 'date' => '2026-12-17', 'is_snack' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(60, PersonalExpense::sole()->amount);
        $this->assertEquals(60, Expense::sole()->amount);
        $this->assertSame('personal', $vada->fresh()->book);

        $this->delete(route('food.destroy', $vada));
        $this->assertEquals(20, PersonalExpense::sole()->amount);
        $this->delete(route('food.destroy', $puff));
        $this->assertSame(0, PersonalExpense::query()->count());
        $this->assertSame(0, Expense::query()->count());
    }

    public function test_the_tabs_keep_them_apart(): void
    {
        $this->add(['expense_mode' => 'none']);
        $this->add(['book' => 'personal', 'expense_mode' => 'none', 'items' => [['item_name' => 'Pale buri', 'amount' => 100]]]);

        $this->get(route('food.index'))->assertOk()->assertSee('Vada pav')->assertSee('Pale buri')->assertViewHas('monthlySnackSpend', 150.0);
        $this->get(route('food.index', ['book' => 'personal']))->assertOk()->assertDontSee('Vada pav')->assertSee('Pale buri')->assertViewHas('monthlySnackSpend', 100.0);
        $this->get(route('food.index', ['book' => 'normal']))->assertOk()->assertSee('Vada pav')->assertDontSee('Pale buri')->assertViewHas('monthlySnackSpend', 50.0);
    }

    public function test_personal_food_never_goes_under_a_normal_expense(): void
    {
        $dinner = Expense::create([
            'user_id' => $this->user->id, 'category_id' => ExpenseCategory::create(['name' => 'Eating out', 'user_id' => $this->user->id])->id,
            'amount' => 500, 'gst_amount' => 0, 'date' => '2026-12-17', 'time' => '19:00', 'description' => 'Dinner', 'payment_method' => 'Cash',
        ]);
        $this->add(['book' => 'personal', 'expense_mode' => 'none', 'parent_expense_id' => $dinner->id]);
        $item = FoodEntry::query()->first();
        $this->assertNull($item->expense_id);

        $this->put(route('food.update', $item), ['item_name' => 'Vada pav', 'amount' => 30, 'date' => '2026-12-17', 'parent_expense_id' => $dinner->id])
            ->assertSessionHasErrors('parent_expense_id');
        $this->get(route('expenses.show', $dinner))->assertOk()->assertDontSee('Vada pav');

        // An item without an expense can change lists
        $this->put(route('food.update', $item), ['item_name' => 'Vada pav', 'amount' => 30, 'date' => '2026-12-17', 'book' => 'normal'])->assertSessionHasNoErrors();
        $this->assertSame('normal', $item->fresh()->book);
    }
}
