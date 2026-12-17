<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\FamilyMember;
use App\Models\PaymentWallet;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\DailyRegisterService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A personal expense paid by more than one person, and the user's own part: adjustment, normal expense or neither.
 */
class PersonalPayersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private PersonalExpenseCategory $food;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->food = PersonalExpenseCategory::create(['name' => 'Food', 'user_id' => $this->user->id]);
        PaymentWallet::create(['user_id' => $this->user->id, 'payment_method' => 'Cash', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        PaymentWallet::create(['user_id' => $this->user->id, 'payment_method' => 'UPI', 'is_enabled' => true, 'opening_balance' => 1000, 'opening_as_of' => '2026-12-01']);
        $this->actingAs($this->user);
    }

    /**
     * The hotel bill: 208, Grandfather gave 500 and got 302 back, I gave 10.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function hotel(array $changes = []): array
    {
        return [
            'amount' => 208, 'date' => '2026-12-17', 'time' => '18:00', 'description' => 'Ananda Sweets', 'category_id' => $this->food->id, 'has_people' => 1,
            'people' => [
                ['name' => 'Grandfather', 'given' => 500, 'change' => 302, 'payment_method' => 'Cash'],
                ['name' => 'Me', 'given' => 10, 'change' => '', 'payment_method' => 'Cash'],
            ],
            ...$changes,
        ];
    }

    private function balance(string $method = 'Cash'): float
    {
        return app(WalletService::class)->balanceFor($this->user->id, PaymentWallet::query()->where('payment_method', $method)->firstOrFail());
    }

    /**
     * @return array<string, mixed>
     */
    private function registerDay(string $date = '2026-12-17'): array
    {
        return app(DailyRegisterService::class)->getRegisterForDate($this->user, $date);
    }

    public function test_the_hotel_bill_with_my_part_as_an_adjustment(): void
    {
        $this->post(route('personal-expenses.store'), $this->hotel(['my_part' => 'adjustment']))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Personal expense recorded successfully! ₹10.00 is an adjustment in your register.');

        $bill = PersonalExpense::query()->sole();
        $this->assertSame([208.0, 'Grandfather', 10.0, 'Grandfather + Me'], [$bill->totalAmount(), $bill->done_by, $bill->myPart(), $bill->paidByLabel()]);
        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(990.0, $this->balance());
        $this->assertSame(1000.0, $this->balance('UPI'));

        $cash = $this->registerDay()['categories']['Cash'];
        $this->assertSame([10.0, 0.0], [$cash['outflow'], $cash['inflow']]);
        $this->assertSame(['Adjustment: Ananda Sweets', 'My part of ₹208.00'], [$cash['expense_items'][0]['description'], $cash['expense_items'][0]['notes']]);

        $this->get(route('personal-expenses.index'))->assertOk()->assertSee('Grandfather + Me')->assertSee('Adjustment ₹10.00');
        $this->get(route('personal-expenses.show', $bill))->assertOk()->assertSee('got ₹302.00 back')->assertSee('is an adjustment');
        $this->get(route('daily-balances.index'))->assertOk()->assertSee('Adjustment: Ananda Sweets');
        $people = $this->get(route('finance.index', ['view' => 'personal']))->viewData('spent')['people'];
        $this->assertSame(['Grandfather' => 198.0, 'Me' => 10.0], $people->pluck('total', 'name')->all());

        // Archived and deleted: the money is back
        $bill->update(['is_archived' => true]);
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_my_part_as_a_normal_expense_counts_once(): void
    {
        $this->post(route('personal-expenses.store'), $this->hotel(['my_part' => 'expense', 'notes' => 'Evening']))->assertSessionHasNoErrors();

        $copy = Expense::query()->sole();
        $this->assertSame([10.0, 'Cash'], [$copy->totalAmount(), $copy->payment_method]);
        $this->assertStringContainsString('Total bill: ₹208.00, my part only. Paid with Grandfather.', $copy->notes);
        $this->assertSame(990.0, $this->balance());
        $this->assertSame(208.0, $this->get(route('finance.index'))->viewData('spent')['total']);
        $this->assertSame(10.0, $this->get(route('finance.index', ['view' => 'normal']))->viewData('spent')['total']);

        // Changed to an adjustment, then to neither
        $bill = PersonalExpense::query()->sole();
        $this->get(route('personal-expenses.edit', $bill))->assertOk()->assertSee('"my_part":"expense"', false)->assertSee('"given":"500.00"', false);
        $this->put(route('personal-expenses.update', $bill), $this->hotel(['my_part' => 'adjustment']))->assertSessionHasNoErrors();
        $this->assertSame([0, null, true], [Expense::query()->count(), $bill->fresh()->expense_id, $bill->fresh()->adjusts_register]);
        $this->assertSame(990.0, $this->balance());
        $this->put(route('personal-expenses.update', $bill), $this->hotel(['my_part' => 'none']))->assertSessionHasNoErrors();
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_a_bill_with_one_payer_by_several_methods_and_change_another_way(): void
    {
        $one = ['amount' => 100, 'date' => '2026-12-17', 'category_id' => $this->food->id, 'done_by' => 'Me', 'my_part' => 'adjustment'];
        $this->post(route('personal-expenses.store'), [...$one, 'add_group_expense' => 1, 'group_expenses' => [['amount' => 60, 'payment_method' => 'UPI'], ['amount' => 40, 'payment_method' => 'Cash']]])->assertSessionHasNoErrors();
        $this->assertSame([960.0, 940.0], [$this->balance(), $this->balance('UPI')]);

        // 100 by UPI for a cost of 80, 20 back in cash
        $this->post(route('personal-expenses.store'), [...$one, 'amount' => 80, 'payment_method' => 'UPI', 'has_change' => 1, 'change_received' => 20, 'change_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame([980.0, 840.0], [$this->balance(), $this->balance('UPI')]);
        $day = $this->registerDay()['categories'];
        $this->assertSame([20.0, 40.0, 160.0], [$day['Cash']['inflow'], $day['Cash']['outflow'], $day['UPI']['outflow']]);

        // Somebody else paid: nothing of mine
        $this->post(route('personal-expenses.store'), [...$one, 'done_by' => 'Father'])->assertSessionHasNoErrors();
        $this->assertFalse(PersonalExpense::query()->latest('id')->first()->adjusts_register);
        $this->assertSame(980.0, $this->balance());
    }

    public function test_the_people_must_add_up_to_the_bill(): void
    {
        $store = fn (array $people, array $more = []) => $this->post(route('personal-expenses.store'), $this->hotel(['people' => $people, ...$more]));
        $me = ['name' => 'Me', 'given' => 10, 'payment_method' => 'Cash'];

        $store([['name' => 'Grandfather', 'given' => 500, 'change' => 392, 'payment_method' => 'Cash'], $me])->assertSessionHasErrors(['people' => 'Given less change is ₹118.00, but the bill is ₹208.00.']);
        $store([['name' => 'Grandfather', 'given' => 100, 'change' => 200, 'payment_method' => 'Cash'], $me])->assertSessionHasErrors('people.0.change');
        $store([$me])->assertSessionHasErrors('people');
        $store([['name' => '', 'given' => 198, 'payment_method' => 'Cash'], $me])->assertSessionHasErrors('people.0.name');
        $store(['a', 'b'])->assertSessionHasErrors('people');
        $this->assertSame(0, PersonalExpense::query()->count());
    }

    public function test_a_shared_bill_without_me_has_no_normal_expense(): void
    {
        $people = [['name' => 'Father', 'given' => 108, 'payment_method' => 'Cash'], ['name' => 'Mother', 'given' => 100, 'payment_method' => 'Cash']];
        $this->post(route('personal-expenses.store'), $this->hotel(['people' => $people, 'my_part' => 'expense']))->assertSessionHasNoErrors();
        $bill = PersonalExpense::query()->sole();
        $this->assertSame(0, Expense::query()->count());
        $this->post(route('personal-expenses.convert-to-normal', $bill))->assertSessionHas('error');
        $this->get(route('personal-expenses.index', ['done_by' => 'Mother']))->assertSee('Father + Mother');
        $this->get(route('personal-expenses.index', ['done_by' => 'Me']))->assertDontSee('Father + Mother');
    }

    public function test_somebody_typed_with_other_is_saved_as_a_family_member(): void
    {
        $data = $this->hotel(['my_part' => 'none', '_other' => [['field' => 'people[0][name]', 'value' => 'Uncle Mani', 'save' => '1']]]);
        $data['people'][0]['name'] = 'Other';
        $this->post(route('personal-expenses.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame('Uncle Mani + Me', PersonalExpense::query()->sole()->paidByLabel());
        $this->assertTrue(FamilyMember::query()->where('name', 'Uncle Mani')->exists());
    }

    public function test_a_copy_keeps_the_people_and_editing_without_the_row_removes_them(): void
    {
        $this->post(route('personal-expenses.store'), $this->hotel(['my_part' => 'adjustment']));
        $bill = PersonalExpense::query()->sole();
        $copied = $this->get(route('personal-expenses.create', ['from' => $bill->id]))->assertOk()->viewData('copiedValues');
        $this->assertSame(['500.00', '302.00'], [$copied['people'][0]['given'], $copied['people'][0]['change']]);

        $this->put(route('personal-expenses.update', $bill), ['amount' => 208, 'date' => '2026-12-17', 'category_id' => $this->food->id, 'payment_method' => 'Cash', 'done_by' => 'Me', 'has_people' => 0, 'my_part' => 'adjustment'])->assertSessionHasNoErrors();
        $this->assertSame([0, 208.0], [$bill->payers()->count(), $bill->fresh()->myPart()]);
    }

    public function test_each_person_has_their_own_choice(): void
    {
        $default = fn (): string => $this->get(route('personal-expenses.create'))->assertOk()->viewData('myPartDefault');
        $this->assertSame('', $default());
        foreach (['adjustment' => 'adjustment', 'expense' => 'expense', 'off' => 'none', 'ask' => ''] as $choice => $starts) {
            $this->post(route('settings.choices'), ['my_part' => $choice])->assertSessionHasNoErrors();
            $this->assertSame($starts, $default());
        }
        $this->post(route('settings.choices'), ['my_part' => 'off']);
        $this->post(route('settings.choices'), ['my_part' => 'x'])->assertSessionHasErrors('my_part');
        $this->get(route('settings.index'))->assertOk()->assertSee('My choices');

        $other = User::factory()->create(['is_active' => true]);
        $this->assertSame('ask', UserSetting::getFor($other->id, UserSetting::MY_PART, 'ask'));
    }
}
