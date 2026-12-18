<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\FamilyMoneyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One person gives a big note, another adds a little, change comes back, and somebody keeps it.
 */
class KeptChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private PersonalExpenseCategory $snacks;

    private ExpenseCategory $food;

    private FamilyMember $abba;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 20:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->snacks = PersonalExpenseCategory::create(['name' => 'Snacks', 'user_id' => $this->user->id]);
        $this->food = ExpenseCategory::create(['name' => 'Food', 'user_id' => $this->user->id]);
        $this->abba = FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Abba', 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function bill(array $changes = []): array
    {
        return [
            'amount' => 208, 'date' => '2026-12-18', 'time' => '18:00', 'description' => 'Snacks', 'category_id' => $this->snacks->id, 'payment_method' => 'Cash',
            'done_by' => 'Abba', 'has_people' => 0, 'has_change' => 1, 'change_received' => 302, 'change_added_amount' => 10, 'change_added_by' => 'Me', 'my_part' => 'adjustment', ...$changes,
        ];
    }

    private function inHand(): float
    {
        return app(FamilyMoneyService::class)->balances($this->user->id)->firstWhere('member.id', $this->abba->id)['inHand'];
    }

    /**
     * @return array<string, array{float, float, float, string, string}>
     */
    public static function bills(): array
    {
        return [
            'he gives the note, I add' => [208, 302, 10, 'Abba', 'Me'],
            'I give the note, he adds' => [208, 302, 10, 'Me', 'Abba'],
            'paise' => [99.5, 400.75, 0.25, 'Abba', 'Me'],
            'he pays nearly nothing' => [60, 200, 60, 'Abba', 'Me'],
        ];
    }

    #[DataProvider('bills')]
    public function test_each_person_counts_what_they_really_paid(float $cost, float $change, float $added, string $giver, string $adder): void
    {
        $this->post(route('personal-expenses.store'), $this->bill(['amount' => $cost, 'change_received' => $change, 'change_added_amount' => $added, 'done_by' => $giver, 'change_added_by' => $adder]))->assertSessionHasNoErrors();

        $bill = PersonalExpense::sole();
        $paid = $bill->payers->mapWithKeys(fn ($payer): array => [$payer->name => $payer->paid()])->all();
        $this->assertEquals([$giver => round($cost - $added, 2), $adder => $added], $paid);
        $this->assertEquals([$cost, $paid['Me']], [$bill->totalAmount(), $bill->myPart()]);
        $this->assertEquals(1000 - $paid['Abba'], $this->inHand());
        $this->assertSame(0, FamilyMove::count());
    }

    public function test_nothing_added_stays_a_bill_of_one_person(): void
    {
        $this->post(route('personal-expenses.store'), $this->bill(['change_added_amount' => '']))->assertSessionHasNoErrors();

        $bill = PersonalExpense::sole();
        $this->assertSame([0, 'Abba', 302.0, 0.0], [$bill->payers()->count(), $bill->done_by, $bill->changeReceived(), $bill->myPart()]);
        $this->assertSame(792.0, $this->inHand());
    }

    public function test_change_i_kept_is_a_money_move_and_my_income_when_asked(): void
    {
        $this->post(route('personal-expenses.store'), $this->bill(['change_kept_by' => 'Me']))->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'The change of ₹302.00 kept by Me is in Family money.'));

        $move = FamilyMove::sole();
        $this->assertSame(['Abba', 'Me', 302.0, 'Change of Snacks', null], [$move->giver(), $move->taker(), (float) $move->amount, $move->notes, $move->income_id]);
        // The whole note left his hand: 198 spent and 302 given to me
        $this->assertSame(500.0, $this->inHand());
        $this->assertSame(10.0, PersonalExpense::sole()->myPart());

        $this->post(route('personal-expenses.store'), $this->bill(['change_kept_by' => 'Me', 'change_is_income' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([302.0, 'Abba'], [(float) Income::sole()->amount, Income::sole()->source]);
    }

    public function test_anybody_can_keep_the_change(): void
    {
        $mother = FamilyMember::create(['user_id' => $this->user->id, 'name' => 'Mother']);
        $this->post(route('personal-expenses.store'), $this->bill(['change_added_amount' => '', 'change_kept_by' => 'Mother', 'change_is_income' => 1]))->assertSessionHasNoErrors();
        $this->assertSame([$this->abba->id, $mother->id], [FamilyMove::sole()->from_member_id, FamilyMove::sole()->to_member_id]);
        $this->assertSame(0, Income::count());

        // The giver keeping it is the usual case; a giver who is no member yet becomes one
        $this->post(route('personal-expenses.store'), $this->bill(['change_kept_by' => 'Abba']))->assertSessionHasNoErrors();
        $this->assertSame(1, FamilyMove::count());
        $this->post(route('personal-expenses.store'), $this->bill(['done_by' => 'Uncle', 'change_kept_by' => 'Abba']))->assertSessionHasNoErrors();
        $this->assertSame('Uncle', FamilyMove::query()->latest('id')->first()->giver());

        $this->post(route('personal-expenses.store'), $this->bill(['change_kept_by' => 'Stranger']))->assertSessionHasErrors('change_kept_by');
        $this->assertSame(3, PersonalExpense::count());
    }

    public function test_wrong_values_save_nothing(): void
    {
        $this->post(route('personal-expenses.store'), $this->bill(['change_added_by' => 'Abba']))->assertSessionHasErrors('change_added_by');
        $this->post(route('personal-expenses.store'), $this->bill(['change_added_amount' => 300]))->assertSessionHasErrors('change_received');
        $this->post(route('personal-expenses.store'), $this->bill(['change_added_amount' => 'x']))->assertSessionHasErrors('change_added_amount');
        $this->assertSame([0, 0], [PersonalExpense::count(), FamilyMove::count()]);
    }

    /**
     * @param  array<string, mixed>  $split
     * @return array<string, mixed>
     */
    private function withFriend(Friend $friend, array $split = []): array
    {
        return [
            'amount' => 208, 'date' => '2026-12-18', 'time' => '18:00', 'description' => 'Snacks', 'category_id' => $this->food->id, 'payment_method' => 'Cash', 'notes' => 'Evening',
            'has_payers' => 1, 'record_as_combination' => 1, 'split_my_share' => 104, 'split_paid_by_me_amount' => 10,
            'splits' => [['friend_id' => $friend->id, 'friend_share' => 104, 'paid_by_friend_amount' => 500, 'change_back' => 302, 'payment_method' => 'Cash', ...$split]],
        ];
    }

    public function test_a_friend_in_a_normal_expense_counts_what_they_really_paid(): void
    {
        $friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi', 'role' => 'Friend']);
        $this->post(route('expenses.store'), $this->withFriend($friend))->assertSessionHasNoErrors();

        $split = FriendSplit::sole();
        $this->assertSame([198.0, 10.0, -94.0], [(float) $split->paid_by_friend_amount, (float) $split->paid_by_me_amount, $split->netAmount()]);
        $this->assertStringContainsString('Ravi gave ₹500.00, change back ₹302.00.', Expense::sole()->notes);
        $this->assertSame([0, 0], [CreditDebt::count(), Income::count()]);

        $this->post(route('expenses.store'), $this->withFriend($friend, ['change_kept' => 'owe']))->assertSessionHasNoErrors();
        $this->assertSame(['credit', 302.0, $friend->id], [CreditDebt::sole()->type, (float) CreditDebt::sole()->amount, CreditDebt::sole()->friend_id]);
        $this->post(route('expenses.store'), $this->withFriend($friend, ['change_kept' => 'income']))->assertSessionHasNoErrors();
        $this->assertSame([302.0, 'Ravi'], [(float) Income::sole()->amount, Income::sole()->source]);
    }

    public function test_a_refused_normal_expense_comes_back_as_typed(): void
    {
        $friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi', 'role' => 'Friend']);
        $this->from(route('expenses.create'))->post(route('expenses.store'), $this->withFriend($friend, ['change_back' => 600]))->assertSessionHasErrors('splits.0.change_back');

        $this->from(route('expenses.create'))->post(route('expenses.store'), [...$this->withFriend($friend), 'description' => ''])->assertSessionHasErrors('description');
        $html = $this->get(route('expenses.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/"paid_by_friend_amount":"?500"?/', $html);
        $this->assertStringContainsString('"notes":"Evening"', $html);
        $this->assertSame(0, Expense::count());
    }
}
