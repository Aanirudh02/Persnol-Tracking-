<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyRegisterService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Expenses with an amount that is not exact: kept in the Approximation section until the real one replaces them.
 */
class ApproximationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $groceries;

    private PersonalExpenseCategory $family;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = $this->newUser();
        $this->groceries = ExpenseCategory::create(['name' => 'Groceries', 'user_id' => $this->user->id]);
        $this->family = PersonalExpenseCategory::create(['name' => 'Family', 'user_id' => $this->user->id]);
        PaymentWallet::create(['user_id' => $this->user->id, 'payment_method' => 'Cash', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        $this->actingAs($this->user);
    }

    private function newUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function fields(array $changes = []): array
    {
        return [
            'amount' => 200, 'date' => '2026-12-17', 'time' => '20:00', 'description' => 'Vegetables', 'payment_method' => 'Cash',
            'category_id' => $this->groceries->id, ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function personalFields(array $changes = []): array
    {
        return $this->fields(['category_id' => $this->family->id, 'done_by' => 'Me', 'my_part' => 'none', ...$changes]);
    }

    private function cash(): float
    {
        return app(WalletService::class)->balanceFor($this->user->id, PaymentWallet::query()->where('payment_method', 'Cash')->firstOrFail());
    }

    public function test_an_approximate_expense_counts_and_is_marked_everywhere(): void
    {
        $this->post(route('approximations.store'), $this->fields())->assertRedirect(route('approximations.index'));
        $expense = Expense::sole();

        $this->assertTrue($expense->is_approximate);
        $this->assertStringContainsString('Vegetables (approx)', json_encode(app(DailyRegisterService::class)->getRegisterForDate($this->user, '2026-12-17')));
        $this->get(route('approximations.index'))->assertOk()->assertSeeInOrder(['Vegetables', 'about ₹200', 'Make it real']);
        $this->get(route('expenses.index'))->assertOk()->assertSee('Open in Approximation')->assertSee('The amount is not exact yet');
        $this->get(route('all-expenses.index'))->assertOk()->assertSee('The amount is not exact yet');
        $this->get(route('finance.index'))->assertOk()->assertSee('1 approximate amount, about ₹200.00')->assertSee('The amount is not exact yet');
    }

    public function test_it_is_opened_changed_and_deleted_only_in_its_section(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $expense = Expense::sole();

        $this->get(route('expenses.edit', $expense))->assertRedirect(route('approximations.index'));
        $this->delete(route('expenses.destroy', $expense))->assertRedirect(route('approximations.index'));
        $this->assertNotNull($expense->fresh());

        $this->post(route('approximations.update', 'normal-'.$expense->id), $this->fields(['amount' => 250, 'description' => 'Vegetables and fruit']))->assertRedirect(route('approximations.index'));
        $this->assertEquals(250, $expense->fresh()->amount);
        $this->assertEquals(250, $expense->fresh()->approx_amount);

        // To the personal list, then away
        $key = 'normal-'.$expense->id;
        $this->get(route('approximations.edit', $key))->assertOk()->assertSee(e(route('approximations.create', ['book' => 'personal', 'approx' => $key])), false)->assertDontSee('Reason for change');
        $this->get(route('approximations.create', ['book' => 'personal', 'approx' => $key, 'amount' => '260']))->assertOk()->assertViewHas('values', fn (array $values): bool => $values['amount'] === '260' && $values['description'] === 'Vegetables and fruit');
        $this->post(route('approximations.store', ['book' => 'personal']), $this->personalFields(['approx' => $key]))->assertSessionHasNoErrors();
        $personal = PersonalExpense::sole();
        $this->assertTrue($personal->is_approximate);
        $this->assertDatabaseCount('expenses', 0);
        $this->get(route('personal-expenses.edit', $personal))->assertRedirect(route('approximations.index'));
        $this->get(route('personal-expenses.index'))->assertOk()->assertSee('Open in Approximation');
        $this->delete(route('approximations.destroy', 'personal-'.$personal->id))->assertRedirect(route('approximations.index'));
        $this->assertDatabaseCount('personal_expenses', 0);
    }

    public function test_the_actual_amount_replaces_it(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $key = 'normal-'.Expense::sole()->id;

        $this->get(route('expenses.create', ['approx' => $key]))->assertOk()->assertSee('name="approx" value="'.$key.'"', false)->assertSee('Vegetables');
        $this->post(route('expenses.store'), [
            'amount' => 208, 'gst_amount' => 0, 'date' => '2026-12-17', 'time' => '20:00', 'description' => 'Vegetables',
            'category_id' => $this->groceries->id, 'payment_method' => 'Cash', 'paid_by' => 'Me', 'approx' => $key,
        ])->assertSessionHasNoErrors();

        $real = Expense::withTrashed()->sole();
        $this->assertFalse($real->is_approximate);
        $this->assertEquals(208, $real->amount);
        $this->assertEquals(200, $real->approx_amount);
        $this->get(route('approximations.index'))->assertOk()->assertSeeInOrder(['Made real', 'Vegetables', '₹200', '₹208', '₹8 more']);
    }

    public function test_an_actual_paid_with_two_methods_shares_the_approximate_amount(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $this->post(route('expenses.store'), [
            'amount' => 200, 'gst_amount' => 0, 'date' => '2026-12-17', 'time' => '20:00', 'description' => 'Vegetables', 'category_id' => $this->groceries->id,
            'payment_method' => 'Cash', 'paid_by' => 'Me', 'approx' => 'normal-'.Expense::sole()->id, 'add_group_expense' => 1,
            'group_expenses' => [['amount' => 150, 'payment_method' => 'Cash'], ['amount' => 50, 'payment_method' => 'UPI']],
        ])->assertSessionHasNoErrors();

        $this->assertEquals([150, 50], Expense::query()->orderBy('id')->pluck('approx_amount')->map(fn ($amount): float => (float) $amount)->all());
    }

    public function test_a_normal_one_can_be_made_real_as_a_personal_expense(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $key = 'normal-'.Expense::sole()->id;

        $this->get(route('personal-expenses.create', ['approx' => $key]))->assertOk()->assertSee('Vegetables');
        $this->post(route('personal-expenses.store'), [
            'amount' => 190, 'gst_amount' => 0, 'date' => '2026-12-17', 'time' => '20:00', 'description' => 'Vegetables', 'category_id' => $this->family->id,
            'payment_method' => 'Cash', 'done_by' => 'Me', 'classification' => 'necessary', 'my_part' => 'none', 'approx' => $key,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('expenses', 0);
        $this->assertEquals(200, PersonalExpense::sole()->approx_amount);
        $this->get(route('approximations.index'))->assertSee('₹10 less');
    }

    public function test_my_part_of_a_personal_one(): void
    {
        $before = $this->cash();
        $this->post(route('approximations.store', ['book' => 'personal']), $this->personalFields(['my_part' => 'expense']));
        $personal = PersonalExpense::sole();
        $this->assertTrue(Expense::sole()->is_approximate);
        $this->assertSame($before - 200, $this->cash());
        $this->get(route('approximations.index'))->assertViewHas('waiting', fn ($waiting): bool => $waiting->count() === 1)->assertSee('also a normal expense');

        $this->post(route('approximations.update', 'personal-'.$personal->id), $this->personalFields(['my_part' => 'adjustment']));
        $this->assertDatabaseCount('expenses', 0);
        $this->assertTrue($personal->fresh()->adjusts_register);
        $this->assertSame($before - 200, $this->cash());

        // Paid by somebody else: nothing of mine to count
        $this->post(route('approximations.update', 'personal-'.$personal->id), $this->personalFields(['done_by' => 'Mother', 'my_part' => 'expense', 'has_people' => 0]));
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame($before, $this->cash());
    }

    public function test_wrong_values_and_other_peoples_rows_are_refused(): void
    {
        $this->post(route('approximations.store'), $this->fields(['amount' => 0, 'category_id' => '', 'description' => '']))->assertSessionHasErrors(['amount', 'category_id', 'description']);
        $this->assertDatabaseCount('expenses', 0);
        $this->post(route('approximations.store'), $this->fields());
        $key = 'normal-'.Expense::sole()->id;

        $this->actingAs($this->newUser());
        $this->delete(route('approximations.destroy', $key))->assertNotFound();
        $this->get(route('approximations.edit', $key))->assertNotFound();
        $this->post(route('approximations.update', $key), $this->fields())->assertNotFound();
        $this->get(route('expenses.create', ['approx' => $key]))->assertNotFound();
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_bulk_actions_leave_it_alone(): void
    {
        $this->post(route('approximations.store'), $this->fields());

        $this->postJson(route('expenses.bulk.preview'), ['action' => 'delete', 'ids' => [Expense::sole()->id]])
            ->assertOk()->assertSee('Approximate: change it in Approximation');
    }

    public function test_the_form_has_everything_a_normal_expense_has(): void
    {
        $this->get(route('approximations.create'))->assertOk()
            ->assertSee('About how much')->assertSee('Include GST')->assertSee('Change received')->assertSee('More than one method')
            ->assertSee('Combination')->assertSee('Receipt photo')->assertSee('Save &amp; add another', false)->assertDontSee('Under parent expense');
        $this->get(route('approximations.create', ['book' => 'personal']))->assertOk()->assertSee('Several people paid')->assertSee('Done to')->assertSee('The part paid by me');

        $this->post(route('approximations.store'), $this->fields(['add_another' => 1]))->assertRedirect(route('approximations.create'));
    }

    public function test_two_methods_and_gst_stay_one_record_and_come_back_in_the_forms(): void
    {
        $this->post(route('approximations.store'), $this->fields([
            'has_gst' => 1, 'gst_amount' => 10, 'payment_method' => 'Split', 'add_group_expense' => 1,
            'group_expenses' => [['amount' => 160, 'payment_method' => 'Cash'], ['amount' => 50, 'payment_method' => 'UPI']],
        ]))->assertSessionHasNoErrors();

        $expense = Expense::sole();
        $this->assertEquals(210, $expense->totalAmount());
        $this->assertEquals(210, $expense->approx_amount);
        foreach ([route('approximations.edit', 'normal-'.$expense->id), route('expenses.create', ['approx' => 'normal-'.$expense->id])] as $url) {
            $data = $this->get($url)->assertOk()->original->getData();
            $values = $data['values'] ?? $data['copiedValues'];
            $this->assertSame(['Cash', 'UPI'], array_column($values['lines'], 'payment_method'));
        }
    }

    public function test_friends_who_paid_are_kept_and_go_with_it(): void
    {
        $friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Nithish']);
        $this->post(route('approximations.store'), $this->fields([
            'has_payers' => 1, 'split_my_share' => 120, 'split_paid_by_me_amount' => 200,
            'splits' => [['friend_id' => $friend->id, 'friend_share' => 80, 'paid_by_friend_amount' => 0, 'payment_method' => 'Cash']],
        ]))->assertSessionHasNoErrors();

        $expense = Expense::sole();
        $this->assertTrue($expense->is_approximate);
        $this->assertDatabaseCount('friend_splits', 1);
        $key = 'normal-'.$expense->id;
        $this->get(route('approximations.edit', $key))->assertOk()->assertViewHas('values', fn (array $values): bool => (int) $values['payers'][0]['friend_id'] === $friend->id);

        // A friend already paid: it cannot be replaced or deleted before that payment goes
        $split = FriendSplit::sole();
        $payment = $split->payments()->create(['user_id' => $this->user->id, 'amount' => 20, 'direction' => 'in', 'payment_method' => 'Cash', 'paid_on' => '2026-12-17']);
        $this->delete(route('approximations.destroy', $key))->assertSessionHas('error');
        $this->post(route('expenses.store'), $this->fields(['approx' => $key]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('expenses', 1);

        $payment->delete();
        $this->delete(route('approximations.destroy', $key))->assertSessionHas('success');
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame(0, FriendSplit::count());
    }

    public function test_photos_go_along_to_the_real_expense(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $approximate = Expense::sole();
        $approximate->update(['receipt_image' => 'receipts/bill.jpg']);
        $approximate->attachments()->create(['user_id' => $this->user->id, 'path' => 'photos/one.jpg', 'kind' => 'image']);

        $this->post(route('expenses.store'), $this->fields(['amount' => 205, 'approx' => 'normal-'.$approximate->id]))->assertSessionHasNoErrors();
        $real = Expense::sole();
        $this->assertSame('receipts/bill.jpg', $real->receipt_image);
        $this->assertSame(1, $real->attachments()->count());
    }

    public function test_the_tabs_show_one_kind(): void
    {
        $this->post(route('approximations.store'), $this->fields());
        $this->post(route('approximations.store', ['book' => 'personal']), $this->personalFields(['description' => 'Sweets']));

        $this->get(route('approximations.index'))->assertOk()->assertSee('Vegetables')->assertSee('Sweets');
        $this->get(route('approximations.index', ['book' => 'personal']))->assertOk()->assertSee('Sweets')->assertDontSee('Vegetables');
        $this->get(route('approximations.index', ['book' => 'normal']))->assertOk()->assertSee('Vegetables')->assertDontSee('Sweets');
        $this->get(route('approximations.index', ['book' => 'else']))->assertOk()->assertSee('Vegetables')->assertSee('Sweets');
    }
}
