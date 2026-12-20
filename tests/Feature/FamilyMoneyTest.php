<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Models\Income;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpensePayer;
use App\Models\Role;
use App\Models\User;
use App\Services\FamilyMoneyService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Money in hand per family member, and money moves between them.
 */
class FamilyMoneyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FamilyMember $father;

    private FamilyMember $mother;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 12:00:00');
        $this->user = $this->newUser();
        $this->father = FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Father', 'opening_balance' => 10000, 'opening_as_of' => '2026-12-10']);
        $this->mother = FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Mother', 'opening_balance' => 0, 'opening_as_of' => '2026-12-10']);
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
    private function move(array $changes = []): array
    {
        return ['from' => (string) $this->father->id, 'to' => (string) $this->mother->id, 'amount' => 3000, 'date' => '2026-12-12', 'payment_method' => 'Cash', ...$changes];
    }

    private function spend(string $by, float $amount, string $date = '2026-12-14'): PersonalExpense
    {
        return PersonalExpense::create([
            'user_id' => $this->user->id, 'category_id' => PersonalExpenseCategory::firstOrCreate(['name' => 'Home', 'user_id' => $this->user->id])->id, 'amount' => $amount, 'gst_amount' => 0,
            'date' => $date, 'time' => '10:00', 'description' => 'Vegetables', 'payment_method' => 'Cash', 'done_by' => $by, 'classification' => 'necessary', 'is_voluntary' => false,
        ]);
    }

    /**
     * @return array<string, float>
     */
    private function inHand(): array
    {
        return app(FamilyMoneyService::class)->balances($this->user->id)->mapWithKeys(fn (array $row): array => [$row['member']->name => $row['inHand']])->all();
    }

    public function test_money_in_hand_is_started_with_plus_taken_less_given_less_spent(): void
    {
        $this->post(route('family-moves.store'), $this->move())->assertSessionHasNoErrors();
        $this->post(route('family-moves.store'), $this->move(['from' => 'outside', 'to' => (string) $this->father->id, 'amount' => 20000]))->assertSessionHasNoErrors();
        $this->spend('mother', 450);
        // Before the starting day, deleted, and from a shared bill
        $this->spend('Mother', 9999, '2026-12-09');
        $this->spend('Mother', 777)->delete();
        $bill = $this->spend('Father', 208);
        PersonalExpensePayer::create(['personal_expense_id' => $bill->id, 'name' => 'Father', 'amount_given' => 500, 'change_back' => 302, 'payment_method' => 'Cash']);
        PersonalExpensePayer::create(['personal_expense_id' => $bill->id, 'name' => 'Me', 'amount_given' => 10, 'change_back' => 0, 'payment_method' => 'Cash']);

        $this->assertSame(['Father' => 26802.0, 'Mother' => 2550.0], $this->inHand());
        $this->get(route('family-money.index'))->assertOk()->assertSeeInOrder(['Father', '₹26,802', 'Mother', '₹2,550']);
        $this->get(route('family-money.show', $this->mother))->assertOk()->assertSeeInOrder(['Vegetables', '−₹450', '₹2,550', 'Taken from Father', '+₹3,000', '₹3,000']);
        $this->get(route('family-money.index', ['tab' => 'who']))->assertOk()->assertSeeInOrder(['Given by', 'to Mother', 'Father', 'Outside']);
    }

    public function test_a_move_is_no_income_until_ticked(): void
    {
        $cash = fn (): float => app(WalletService::class)->balanceFor($this->user->id, PaymentWallet::query()->sole());
        $this->post(route('family-moves.store'), $this->move(['to' => 'me', 'amount' => 500]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('incomes', 0);
        $this->assertSame(1000.0, $cash());

        $move = FamilyMove::sole();
        $this->post(route('family-moves.update', $move), $this->move(['to' => 'me', 'amount' => 600, 'is_linked' => 1]))->assertSessionHasNoErrors();
        $income = Income::sole();
        $this->assertEquals([600, 'Father'], [(float) $income->amount, $income->source]);
        $this->assertSame(1600.0, $cash());

        // The income follows the move, and goes with it
        $this->post(route('family-moves.update', $move), $this->move(['to' => 'me', 'amount' => 700, 'is_linked' => 1]));
        $this->assertEquals(700, Income::sole()->amount);
        $this->get(route('family-money.index', ['tab' => 'moves']))->assertOk()->assertSee('In my Income');
        $this->delete(route('family-moves.destroy', $move));
        $this->assertSame(0, Income::query()->count());
        $this->assertSame(1000.0, $cash());
    }

    public function test_money_i_give_can_be_a_normal_expense_with_a_category(): void
    {
        $category = ExpenseCategory::create(['name' => 'Family', 'user_id' => $this->user->id]);
        $this->post(route('family-moves.store'), $this->move(['from' => 'me', 'is_linked' => 1]))->assertSessionHasErrors('category_id');
        $this->post(route('family-moves.store'), $this->move(['from' => 'me', 'is_linked' => 1, 'category_id' => $category->id]))->assertSessionHasNoErrors();
        $this->assertSame('Given to Mother', Expense::sole()->description);

        $this->post(route('family-moves.update', FamilyMove::sole()), $this->move(['from' => 'me']));
        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(3000.0, $this->inHand()['Mother']);
    }

    public function test_giving_back_goes_the_other_way_and_never_over(): void
    {
        $this->post(route('family-moves.store'), $this->move());
        $move = FamilyMove::sole();
        $back = ['returns_move_id' => $move->id, 'amount' => 1000, 'date' => '2026-12-15', 'payment_method' => 'Cash'];
        $this->post(route('family-moves.store'), $back)->assertSessionHasNoErrors();
        $this->assertSame(['Father' => 8000.0, 'Mother' => 2000.0], $this->inHand());
        $this->get(route('family-money.index', ['tab' => 'moves']))->assertOk()->assertSee('₹2,000 not given back yet');

        $this->post(route('family-moves.store'), [...$back, 'amount' => 2001])->assertSessionHasErrors('amount');
        $this->post(route('family-moves.update', $move), $this->move(['amount' => 900]))->assertSessionHasErrors('amount');
        $this->delete(route('family-moves.destroy', $move));
        $this->assertDatabaseCount('family_moves', 0);
    }

    public function test_the_starting_amount_and_choices_of_a_member(): void
    {
        $uncle = FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Uncle']);
        $this->get(route('family-money.index'))->assertSee('Set what Uncle has now')->assertSee('Set what Uncle started with');
        $this->post(route('family-money.settings', $uncle), ['opening_balance' => 50])->assertSessionHasErrors('opening_as_of');
        $this->post(route('family-money.settings', $uncle), ['opening_balance' => 50, 'opening_as_of' => '2026-12-18', 'add_to_income' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($uncle->fresh()->add_to_income);
        $this->assertSame(50.0, $this->inHand()['Uncle']);
    }

    public function test_names_that_are_no_member_can_be_fixed(): void
    {
        $this->spend('Mom', 100);
        $this->spend('Grandma', 40);
        $this->get(route('family-money.index'))->assertSee('Names that are no family member')->assertSee('Mom')->assertSee('Grandma');

        $this->post(route('family-money.name'), ['name' => 'Mom', 'member' => $this->mother->id])->assertSessionHasNoErrors();
        $this->post(route('family-money.name'), ['name' => 'Grandma', 'member' => 'new'])->assertSessionHasNoErrors();
        $this->assertSame(-100.0, $this->inHand()['Mother']);
        $this->assertCount(0, app(FamilyMoneyService::class)->unknownNames($this->user->id));

        // A new name for a member reaches the expenses, and a name is used once
        $this->put(route('family-members.update', $this->mother), ['name' => 'Amma'])->assertSessionHasNoErrors();
        $this->assertSame(-100.0, $this->inHand()['Amma']);
        $this->post(route('family-members.store'), ['name' => 'amma'])->assertSessionHasErrors('name');
    }

    public function test_wrong_moves_and_other_peoples_records_are_refused(): void
    {
        $this->post(route('family-moves.store'), $this->move(['to' => (string) $this->father->id]))->assertSessionHasErrors('to');
        $this->post(route('family-moves.store'), $this->move(['from' => 'outside', 'to' => 'me']))->assertSessionHasErrors('to');
        $this->post(route('family-moves.store'), $this->move());
        $move = FamilyMove::sole();

        $this->actingAs($this->newUser());
        $this->post(route('family-moves.store'), $this->move())->assertSessionHasErrors(['from', 'to']);
        $this->post(route('family-moves.update', $move), $this->move())->assertForbidden();
        $this->delete(route('family-moves.destroy', $move))->assertForbidden();
        $this->get(route('family-money.show', $this->father))->assertForbidden();
        $this->post(route('family-money.settings', $this->father), [])->assertForbidden();
    }

    public function test_what_a_member_really_has_becomes_a_correction_line(): void
    {
        $this->spend('Father', 300);
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 9500, 'counted_on' => '2026-12-18'])->assertSessionHas('success', 'Father has ₹9,500.00. Corrected by −₹200.00.');
        $this->assertSame(9500.0, $this->inHand()['Father']);
        $this->get(route('family-money.show', $this->father))->assertOk()->assertSeeInOrder(['Corrected to ₹9,500', '−₹200', '₹9,500', 'Vegetables', '−₹300', '₹9,700']);

        // Something forgotten from before makes the correction smaller; something later that day counts after it
        $this->spend('Father', 150, '2026-12-16');
        $this->assertSame(9500.0, $this->inHand()['Father']);
        Carbon::setTestNow('2026-12-18 18:00:00');
        $this->spend('Father', 100, '2026-12-18');
        $this->assertSame(9400.0, $this->inHand()['Father']);
        $this->assertSame(-50.0, app(FamilyMoneyService::class)->balances($this->user->id)->first()['corrected']);

        // An earlier day too, at the end of it. The later one stays
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 9000, 'counted_on' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->assertSame(9400.0, $this->inHand()['Father']);
        $this->assertSame(2, $this->father->corrections()->count());

        // Again on the same day replaces it, the right amount needs none, and it can be removed
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 9450, 'counted_on' => '2026-12-18'])->assertSessionHasNoErrors();
        $this->assertSame([9450.0, 2], [$this->inHand()['Father'], $this->father->corrections()->count()]);
        $this->delete(route('family-money.correction.destroy', $this->father->corrections()->whereDate('date', '2026-12-15')->sole()))->assertSessionHasNoErrors();
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 9450, 'counted_on' => '2026-12-18'])->assertSessionHasNoErrors();
        $this->post(route('family-money.in-hand', $this->mother), ['in_hand' => 0, 'counted_on' => '2026-12-18'])->assertSessionHas('success', 'Mother has ₹0.00, as worked out. Nothing to correct.');
        $this->assertSame([0, 0], [$this->father->corrections()->count(), $this->mother->corrections()->count()]);
    }

    public function test_the_first_amount_in_hand_is_the_starting_amount_of_that_day(): void
    {
        $this->father->update(['opening_balance' => null, 'opening_as_of' => null]);
        $this->spend('Father', 300);
        $this->spend('Father', 200, '2026-12-18');
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 500, 'counted_on' => '2026-12-18'])->assertSessionHasNoErrors();

        $this->assertSame(500.0, $this->inHand()['Father']);
        $this->assertSame(['700.00', '2026-12-18'], [$this->father->fresh()->opening_balance, $this->father->fresh()->opening_as_of->toDateString()]);
        $this->assertSame(0, $this->father->corrections()->count());
    }

    public function test_wrong_amounts_in_hand_and_other_peoples_members_are_refused(): void
    {
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => '', 'counted_on' => '2026-12-18'])->assertSessionHasErrors(['in_hand' => 'Enter the amount.']);
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 5, 'counted_on' => '2026-12-19'])->assertSessionHasErrors('counted_on');
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 5, 'counted_on' => '2026-12-09'])->assertSessionHasErrors(['counted_on' => 'Father starts on 10 Dec 2026. Pick that day or a later one.']);
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 5, 'counted_on' => '2026-12-18'])->assertSessionHasNoErrors();

        $this->actingAs($this->newUser());
        $this->post(route('family-money.in-hand', $this->father), ['in_hand' => 9, 'counted_on' => '2026-12-18'])->assertForbidden();
        $this->delete(route('family-money.correction.destroy', $this->father->corrections()->sole()))->assertForbidden();
    }
}
