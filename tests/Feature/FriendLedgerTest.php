<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\EntryPayment;
use App\Models\Expense;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\Income;
use App\Models\Role;
use App\Models\Settlement;
use App\Models\User;
use App\Services\DailyRegisterService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Friends & Splits, Credits and Debts as one list: payments per entry, extra paid and returned,
 * Settle on a person, and earlier settlements moved to an entry.
 */
class FriendLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Friend $friend;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = $this->userWithRole();
        $this->friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi', 'role' => 'Friend']);
        $this->actingAs($this->user);
    }

    private function userWithRole(): User
    {
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']);
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function split(float $total = 900, float $myShare = 450, ?float $iPaid = null): FriendSplit
    {
        $iPaid ??= $total;

        return FriendSplit::create([
            'user_id' => $this->user->id, 'friend_id' => $this->friend->id, 'description' => 'Dinner', 'date' => '2026-12-10',
            'payment_method' => 'UPI', 'total_amount' => $total, 'my_share' => $myShare, 'friend_share' => $total - $myShare,
            'paid_by_me_amount' => $iPaid, 'paid_by_friend_amount' => $total - $iPaid,
        ]);
    }

    private function creditDebt(string $type, float $amount): CreditDebt
    {
        return CreditDebt::create([
            'user_id' => $this->user->id, 'friend_id' => $this->friend->id, 'type' => $type, 'amount' => $amount, 'amount_paid' => 0,
            'date' => '2026-12-01', 'description' => ucfirst($type).' entry', 'status' => 'yet_to_pay', 'source' => 'manual',
        ]);
    }

    private function net(): float
    {
        return $this->friend->fresh()->getBalance()['net'];
    }

    public function test_split_payments_change_what_is_left_and_the_total(): void
    {
        $split = $this->split();
        $this->assertSame(450.0, $this->net());

        $this->post(route('friend-splits.payments.store', $split), ['amount' => 200, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash'])
            ->assertSessionHasNoErrors();

        $this->assertSame(250.0, $split->fresh()->remaining());
        $this->assertSame(250.0, $this->net());
        $this->assertFalse(EntryPayment::first()->in_register);
    }

    public function test_a_split_i_owe_is_paid_in_the_other_direction(): void
    {
        $split = $this->split(total: 600, myShare: 300, iPaid: 0);
        $this->assertSame(-300.0, $this->net());

        $this->post(route('friend-splits.payments.store', $split), ['amount' => 300, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);

        $this->assertSame(EntryPayment::I_PAID, EntryPayment::first()->direction);
        $this->assertSame(0.0, $this->net());
    }

    public function test_a_split_where_nobody_owes_takes_no_payment(): void
    {
        $split = $this->split(total: 20, myShare: 0, iPaid: 0);
        $split->update(['friend_share' => 20, 'paid_by_friend_amount' => 20]);

        $this->post(route('friend-splits.payments.store', $split), ['amount' => 5, 'paid_on' => '2026-12-12'])->assertSessionHasErrors('amount');
        $this->get(route('friends.show', $this->friend))->assertOk()->assertSee('Nobody owes anything for this split.');
    }

    /**
     * @return array<string, array{0: string, 1: float}>
     */
    public static function creditAndDebt(): array
    {
        // Extra on a credit: the friend owes me. Extra on a debt: I owe the friend.
        return ['credit' => ['credit', 10.0], 'debt' => ['debt', -10.0]];
    }

    #[DataProvider('creditAndDebt')]
    public function test_extra_paid_counts_the_other_way_until_it_is_returned(string $type, float $netWithExtra): void
    {
        $item = $this->creditDebt($type, 300);

        $this->post(route('credits.payments', $item), ['amount' => 310, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame(0.0, (float) $item->remaining());
        $this->assertSame(10.0, $item->extraPaid());
        $this->assertSame('Extra paid', $item->statusLabel());
        $this->assertSame($netWithExtra, $this->net());

        $this->post(route('credits.payments', $item), ['amount' => 11, 'paid_on' => '2026-12-13', 'is_return' => 1])->assertSessionHasErrors('amount');
        $this->post(route('credits.payments', $item), ['amount' => 10, 'paid_on' => '2026-12-13', 'payment_method' => 'Cash', 'is_return' => 1])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame(0.0, $item->extraPaid());
        $this->assertSame('fully_paid', $item->status);
        $this->assertSame(0.0, $this->net());
    }

    public function test_extra_on_a_split_can_be_returned(): void
    {
        $split = $this->split();
        $this->post(route('friend-splits.payments.store', $split), ['amount' => 500, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);
        $this->assertSame(50.0, $split->fresh()->extraPaid());
        $this->assertSame(-50.0, $this->net());

        $this->post(route('friend-splits.payments.store', $split), ['amount' => 50, 'paid_on' => '2026-12-13', 'payment_method' => 'Cash', 'is_return' => 1]);

        $this->assertSame(0.0, $split->fresh()->extraPaid());
        $this->assertSame(0.0, $this->net());
    }

    public function test_only_the_owed_part_of_a_payment_is_filed(): void
    {
        $credit = $this->creditDebt('credit', 300);
        $this->post(route('credits.payments', $credit), ['amount' => 310, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash', 'register_as_expense' => 1])->assertSessionHasNoErrors();
        $this->assertSame(300.0, (float) Expense::sole()->amount);

        $debt = $this->creditDebt('debt', 100);
        $this->post(route('credits.payments', $debt), ['amount' => 120, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);
        $this->post(route('credits.payments.register-income', [$debt, $debt->payments()->sole()]))->assertSessionHas('success');
        $this->assertSame(100.0, (float) Income::sole()->amount);
    }

    public function test_an_entry_paid_extra_can_still_be_edited(): void
    {
        $credit = $this->creditDebt('credit', 300);
        $this->post(route('credits.payments', $credit), ['amount' => 310, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);

        $this->put(route('credits.update', $credit), [
            'type' => 'credit', 'friend_id' => $this->friend->id, 'amount' => 300, 'amount_paid' => 310, 'date' => '2026-12-01', 'description' => 'New words',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New words', $credit->fresh()->description);
        $this->assertSame(10.0, $credit->fresh()->extraPaid());
    }

    public function test_settle_pays_each_entry_with_its_own_amount(): void
    {
        $split = $this->split();
        $debt = $this->creditDebt('debt', 1000);
        $credit = $this->creditDebt('credit', 250);
        $this->assertSame(1200.0, $this->net());

        $this->post(route('friends.settle', $this->friend), [
            'amounts' => ['split-'.$split->id => 450, 'debt-'.$debt->id => 600, 'credit-'.$credit->id => ''],
            'paid_on' => '2026-12-15', 'payment_method' => 'UPI', 'file_payments' => 1,
        ])->assertRedirect(route('friends.show', $this->friend))->assertSessionHasNoErrors();

        $this->assertSame(0.0, $split->fresh()->remaining());
        $this->assertSame(400.0, (float) $debt->fresh()->remaining());
        $this->assertSame(250.0, (float) $credit->fresh()->remaining());
        $this->assertSame(600.0, (float) Income::sole()->amount);
        $this->assertSame(150.0, $this->net());
    }

    public function test_settle_needs_an_amount_and_refuses_other_peoples_entries(): void
    {
        $other = Friend::create(['user_id' => $this->user->id, 'name' => 'Priya', 'role' => 'Friend']);
        $split = $this->split();
        $payload = ['paid_on' => '2026-12-15', 'payment_method' => 'UPI'];

        $this->post(route('friends.settle', $this->friend), [...$payload, 'amounts' => ['split-'.$split->id => '']])->assertSessionHasErrors('amounts');
        $this->post(route('friends.settle', $other), [...$payload, 'amounts' => ['split-'.$split->id => 10]])->assertSessionHasErrors('amounts');
        $this->assertSame(0, EntryPayment::count());
    }

    public function test_the_register_changes_only_on_days_with_a_payment_added_to_it(): void
    {
        $split = $this->split();
        $register = fn (string $date): array => app()->make(DailyRegisterService::class)->getRegisterForDate($this->user, $date);
        $days = ['2026-12-11', '2026-12-12', '2026-12-13'];
        $before = array_map($register, $days);

        $this->post(route('friend-splits.payments.store', $split), ['amount' => 100, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);
        $this->assertEquals($before, array_map($register, $days), 'A payment that was not added to the register must change nothing.');

        $this->put(route('friend-splits.payments.update', [$split, EntryPayment::sole()]), ['amount' => 100, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash', 'in_register' => 1]);
        [$dayBefore, $day, $dayAfter] = array_map($register, $days);

        $this->assertEquals($before[0], $dayBefore);
        $this->assertSame(100.0, $day['categories']['Cash']['inflow']);
        $this->assertSame(100.0, $day['categories']['Cash']['money_back_in']);
        $this->assertSame($before[2]['categories']['Cash']['closing'] + 100.0, $dayAfter['categories']['Cash']['closing']);
        $this->get(route('daily-balances.statement', ['from' => '2026-12-01', 'to' => '2026-12-16']))->assertOk()->assertSee('From Ravi for split: Dinner');
    }

    public function test_an_expense_with_split_payments_is_not_deleted_without_them(): void
    {
        $expense = Expense::create(['user_id' => $this->user->id, 'amount' => 450, 'gst_amount' => 0, 'date' => '2026-12-10', 'description' => 'Dinner', 'payment_method' => 'UPI']);
        $split = $this->split();
        $split->update(['expense_id' => $expense->id]);
        $this->post(route('friend-splits.payments.store', $split), ['amount' => 200, 'paid_on' => '2026-12-12', 'payment_method' => 'Cash']);

        $this->delete(route('expenses.destroy', $expense))->assertSessionHas('error');

        $this->assertNotSoftDeleted($expense);
        $this->assertSame(1, EntryPayment::count());
    }

    public function test_an_earlier_settlement_can_become_a_payment_without_changing_the_total(): void
    {
        $credit = $this->creditDebt('credit', 300);
        $debt = $this->creditDebt('debt', 100);
        $settlement = Settlement::create(['user_id' => $this->user->id, 'friend_id' => $this->friend->id, 'amount' => 120, 'direction' => 'i_paid_friend', 'date' => '2026-12-05', 'payment_method' => 'Cash']);
        $net = $this->net();

        $this->get(route('friends.show', $this->friend))->assertOk()->assertSee('Earlier settlements');
        $this->post(route('friends.settlements.assign', [$this->friend, $settlement]), ['entry' => 'debt-'.$debt->id])->assertSessionHasErrors('entry');
        $this->post(route('friends.settlements.assign', [$this->friend, $settlement]), ['entry' => 'credit-'.$credit->id])->assertSessionHasNoErrors();

        $this->assertSame($net, $this->net());
        $this->assertSame(180.0, (float) $credit->fresh()->remaining());
        $this->assertModelMissing($settlement);
    }

    public function test_people_list_shows_name_status_and_total_and_filters(): void
    {
        $this->split();
        $owed = Friend::create(['user_id' => $this->user->id, 'name' => 'Kumar', 'role' => 'Friend']);
        CreditDebt::create(['user_id' => $this->user->id, 'friend_id' => $owed->id, 'type' => 'credit', 'amount' => 70, 'amount_paid' => 0, 'date' => '2026-12-01', 'status' => 'yet_to_pay', 'source' => 'manual']);

        $this->get(route('friends.index'))->assertOk()->assertSeeInOrder(['Kumar', 'I owe', '₹70.00', 'Ravi', 'Owes me', '₹450.00']);
        $this->get(route('friends.index', ['status' => 'i_owe']))->assertSee(route('friends.show', $owed))->assertDontSee(route('friends.show', $this->friend));
        $this->get(route('friends.index', ['q' => 'rav']))->assertSee(route('friends.show', $this->friend))->assertDontSee(route('friends.show', $owed));
    }

    public function test_equal_amounts_both_ways_still_read_as_open(): void
    {
        $this->creditDebt('credit', 100);
        $this->creditDebt('debt', 100);

        $this->get(route('friends.index'))->assertOk()->assertSee('Equal, still open');
    }

    public function test_splits_credits_and_debts_pages_list_by_status_and_search(): void
    {
        $this->split();
        $this->creditDebt('credit', 300);
        $this->creditDebt('debt', 200);

        $this->get(route('friend-splits.index'))->assertOk()->assertSee('Dinner')->assertSee('₹450.00');
        $this->get(route('friend-splits.index', ['status' => 'settled']))->assertSee('No split matches.');
        $this->get(route('credits.index', ['type' => 'credit']))->assertOk()->assertSee('Credit entry')->assertDontSee('Debt entry');
        $this->get(route('credits.index', ['type' => 'debt', 'q' => 'nothing like it']))->assertSee('No debt matches.');
    }

    public function test_a_person_can_be_edited_and_is_deleted_only_without_records(): void
    {
        $this->put(route('friends.update', $this->friend), ['name' => 'Ravi K', 'user_type' => 'Friend'])->assertSessionHasNoErrors();
        $this->assertSame('Ravi K', $this->friend->fresh()->name);

        $split = $this->split();
        $this->delete(route('friends.destroy', $this->friend))->assertSessionHas('error');
        $this->assertModelExists($this->friend);

        $split->delete();
        $this->delete(route('friends.destroy', $this->friend))->assertRedirect(route('friends.index'));
        $this->assertModelMissing($this->friend);
    }

    public function test_another_user_cannot_reach_the_person_or_the_payments(): void
    {
        $split = $this->split();
        $this->post(route('friend-splits.payments.store', $split), ['amount' => 10, 'paid_on' => '2026-12-12']);
        $payment = EntryPayment::sole();
        $this->actingAs($this->userWithRole());

        $this->get(route('friends.show', $this->friend))->assertForbidden();
        $this->get(route('friends.edit', $this->friend))->assertForbidden();
        $this->put(route('friends.update', $this->friend), ['name' => 'X', 'user_type' => 'Friend'])->assertForbidden();
        $this->delete(route('friends.destroy', $this->friend))->assertForbidden();
        $this->post(route('friends.settle', $this->friend), [])->assertForbidden();
        $this->post(route('friend-splits.payments.store', $split), ['amount' => 10, 'paid_on' => '2026-12-12'])->assertForbidden();
        $this->put(route('friend-splits.payments.update', [$split, $payment]), ['amount' => 99, 'paid_on' => '2026-12-12'])->assertForbidden();
        $this->delete(route('friend-splits.payments.destroy', [$split, $payment]))->assertForbidden();
        $this->assertSame(10.0, (float) $payment->fresh()->amount);
    }
}
