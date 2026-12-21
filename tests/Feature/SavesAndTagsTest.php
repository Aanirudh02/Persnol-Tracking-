<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * A save is whole or not at all, the tags have one set of names, and nothing is matched or settled for more than is left.
 */
class SavesAndTagsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $categoryId;

    private int $personalCategoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->roles()->sync([Role::where('name', 'Admin')->sole()->id]);
        $this->categoryId = ExpenseCategory::firstOrCreate(['name' => 'Food', 'user_id' => null])->id;
        $this->personalCategoryId = PersonalExpenseCategory::create(['name' => 'Books and pens', 'user_id' => $this->user->id])->id;
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function expense(float $amount = 100, array $more = []): Expense
    {
        return Expense::create(['user_id' => $this->user->id, 'category_id' => $this->categoryId, 'amount' => $amount, 'gst_amount' => 0, 'date' => today(), 'time' => '10:00', 'description' => 'Tea', 'payment_method' => 'Cash', 'paid_by' => 'Me', 'paid_by_type' => 'me', 'is_voluntary' => false, ...$more]);
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function personal(array $more = []): PersonalExpense
    {
        return PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $this->personalCategoryId, 'amount' => 100, 'gst_amount' => 0, 'date' => today(), 'time' => '10:00', 'description' => 'Pen', 'payment_method' => 'Cash', 'is_voluntary' => false, ...$more]);
    }

    private function income(float $amount = 100): Income
    {
        return Income::create(['user_id' => $this->user->id, 'amount' => $amount, 'source' => 'Salary', 'date' => today(), 'time' => '09:00', 'payment_method' => 'Cash', 'tally_mode' => 'tally_current']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function books(): array
    {
        return ['expense' => ['expenses'], 'personal expense' => ['personal-expenses'], 'income' => ['income']];
    }

    #[DataProvider('books')]
    public function test_a_save_that_stops_half_way_leaves_nothing(string $book): void
    {
        $this->mock(AttachmentService::class)->shouldReceive('syncFromRequest')->andThrow(new RuntimeException('No internet'));
        $old = ['expenses' => $this->expense(...), 'personal-expenses' => $this->personal(...), 'income' => $this->income(...)][$book]();
        $form = ['amount' => 250, 'category_id' => ['expenses' => $this->categoryId, 'personal-expenses' => $this->personalCategoryId, 'income' => null][$book], 'source' => 'Gift', 'date' => today()->toDateString(), 'time' => '11:00', 'description' => 'New', 'payment_method' => 'Cash'];

        $this->post(route("{$book}.store"), $form)->assertStatus(500);
        $this->put(route("{$book}.update", $old), $form)->assertStatus(500);

        $this->assertSame(1, $old::query()->count());
        $this->assertSame(100.0, (float) $old->refresh()->amount);
        $this->assertSame(0, DB::table('audit_logs')->whereIn('module', ['expense', 'income'])->count());
    }

    public function test_the_classification_page_knows_the_old_words(): void
    {
        $old = $this->expense(100, ['classification' => 'necessary']);
        $unwanted = $this->expense(40, ['classification' => 'unwanted']);
        $luxury = $this->personal(['classification' => 'Luxury']);
        $this->personal(['classification' => 'necessary', 'amount' => 60]);

        $listed = $this->get(route('classification.index', ['domain' => 'all', 'status' => 'Necessary']))->assertOk()->assertSee('Tagged: Necessary');
        // Both lists are one on this page
        $ids = fn ($page, string $type): array => collect($page->viewData('allItems')->items())->where('type', $type)->map(fn (array $item): int => $item['model']->id)->values()->all();
        $this->assertSame([$old->id], $ids($listed, 'expense'));
        $this->assertCount(1, $ids($listed, 'personal_expense'));
        $this->get(route('classification.index', ['domain' => 'all', 'status' => 'Unnecessary']))->assertOk()->assertViewHas('allItems', fn ($items): bool => collect($items->items())->map(fn (array $item): int => $item['model']->id)->all() === [$unwanted->id]);

        $report = $this->get(route('classification.print', ['domain' => 'all', 'period' => 'all']))->assertOk()->viewData('byClassification');
        $this->assertEquals(['Luxury' => 100, 'Necessary' => 160, 'Unnecessary' => 40], $report->map(fn (array $row): float => $row['amount'])->sortKeys()->all());

        // Saving the page without a change keeps the old word; a new choice and None are saved
        $this->post(route('classification.save'), ['classifications' => ['expense' => [$old->id => 'Necessary', $unwanted->id => 'Emergency'], 'personal_expense' => [$luxury->id => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['necessary', 'Emergency'], [$old->refresh()->classification, $unwanted->refresh()->classification]);
        $none = $this->get(route('classification.index', ['domain' => 'all', 'status' => 'unclassified']))->assertOk();
        $this->assertSame([$luxury->id], $ids($none, 'personal_expense'));
    }

    public function test_every_form_saves_the_names_of_the_list(): void
    {
        DB::table('lookup_options')->insert(['user_id' => $this->user->id, 'type' => 'expense_classification', 'name' => 'School', 'is_active' => true, 'is_system' => false, 'sort_order' => 9]);
        cache()->flush();
        $expense = $this->expense();
        $this->get(route('expenses.index'))->assertOk()->assertSee('<option>School</option>', false)->assertSee('<option>Unnecessary</option>', false)->assertDontSee('Unwanted');
        $this->postJson(route('expenses.bulk.apply'), ['action' => 'classification', 'ids' => [$expense->id], 'classification' => 'School'])->assertOk();
        $this->assertSame('School', $expense->refresh()->classification);
        $this->postJson(route('expenses.bulk.apply'), ['action' => 'classification', 'ids' => [$expense->id], 'classification' => 'Nonsense'])->assertJsonValidationErrors('classification');

        $this->post(route('personal-expenses.store'), ['category_id' => $this->personalCategoryId, 'amount' => 10, 'date' => today()->toDateString(), 'classification' => 'unwanted'])->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), ['category_id' => $this->categoryId, 'description' => 'Tea', 'amount' => 11, 'date' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame('Unnecessary', PersonalExpense::where('amount', 10)->sole()->classification);
        $this->assertSame('Necessary', Expense::where('amount', 11)->sole()->classification);
    }

    public function test_income_is_never_matched_for_more_than_is_left(): void
    {
        $income = $this->income(100);
        $expense = $this->expense(100.01);
        $this->post(route('income.tally', $income), ['expense_id' => $expense->id, 'allocated_amount' => 100.01])->assertSessionHasErrors('allocated_amount');
        $this->assertSame(0, IncomeExpenseTally::count());
        $this->post(route('income.tally', $income), ['expense_id' => $expense->id, 'allocated_amount' => 100])->assertSessionHasNoErrors();

        $small = $this->expense(50);
        $this->post(route('income.tally', $this->income(80)), ['expense_id' => $small->id, 'allocated_amount' => 50.01])->assertSessionHasErrors('allocated_amount');
        $this->assertSame(100.0, (float) IncomeExpenseTally::sum('allocated_amount'));
    }

    private function credit(array $more = []): CreditDebt
    {
        $friend = Friend::firstOrCreate(['user_id' => $this->user->id, 'name' => 'Arun']);

        return CreditDebt::create(['user_id' => $this->user->id, 'friend_id' => $friend->id, 'type' => 'credit', 'amount' => 200, 'amount_paid' => 0, 'status' => 'yet_to_pay', 'date' => today(), 'description' => 'Dinner', 'source' => 'manual', ...$more]);
    }

    public function test_a_credit_is_not_settled_for_more_than_is_left(): void
    {
        $credit = $this->credit();
        $settle = fn (float $paid, float $forgiven) => $this->post(route('credits.settle-discounted', $credit), ['settled_amount' => $paid, 'discount_amount' => $forgiven, 'paid_on' => today()->toDateString()]);

        $settle(150, 51)->assertSessionHasErrors('discount_amount');
        $this->assertSame([0, 'yet_to_pay'], [$credit->payments()->count(), $credit->refresh()->status]);
        $settle(150, 50)->assertSessionHasNoErrors();
        $this->assertSame('fully_paid', $credit->refresh()->status);
        // Already settled, so nothing is left
        $settle(0, 10)->assertSessionHasErrors('discount_amount');
    }

    public function test_a_credit_takes_only_known_statuses(): void
    {
        $credit = $this->credit(['status' => 'old word']);
        $form = ['type' => 'credit', 'friend_id' => $credit->friend_id, 'amount' => 200, 'date' => today()->toDateString(), 'description' => 'Lunch'];

        $this->put(route('credits.update', $credit), [...$form, 'status' => 'made up'])->assertSessionHasErrors('status');
        $this->post(route('credits.store'), [...$form, 'status' => 'made up'])->assertSessionHasErrors('status');
        // An old entry keeps the status it has
        $this->put(route('credits.update', $credit), [...$form, 'status' => 'old word'])->assertSessionHasNoErrors();
        $this->post(route('credits.store'), [...$form, 'status' => 'paid_late'])->assertSessionHasNoErrors();
    }
}
