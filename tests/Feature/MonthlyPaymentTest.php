<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\Friend;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A credit or debt with a part paid every month: "3 of 6 paid", the next date, and Coming up.
 */
class MonthlyPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Friend $friend;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi']);
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function credit(array $extra = []): CreditDebt
    {
        $this->post(route('credits.store'), $this->fields($extra))->assertSessionHasNoErrors();

        return CreditDebt::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function fields(array $extra = []): array
    {
        return ['type' => 'credit', 'friend_id' => $this->friend->id, 'amount' => 6000, 'date' => '2026-12-10', 'description' => 'Phone', 'payment_method' => 'UPI', 'monthly_amount' => 1000, 'monthly_day' => 20, ...$extra];
    }

    private function pay(CreditDebt $item, float $amount, string $date): void
    {
        $this->post(route('credits.payments', $item), ['amount' => $amount, 'paid_on' => $date, 'payment_method' => 'UPI'])->assertSessionHasNoErrors();
    }

    private function next(CreditDebt $item): ?string
    {
        return CreditDebt::query()->find($item->id)->nextMonthlyDate()?->toDateString();
    }

    public function test_it_shows_how_many_are_paid_and_the_next_date(): void
    {
        $credit = $this->credit();
        $this->assertSame('2026-12-20', $this->next($credit));

        // A few days early still covers that month
        $this->pay($credit, 1000, '2026-12-16');
        $this->assertSame('2027-01-20', $this->next($credit));
        $this->get(route('friends.show', $this->friend))->assertOk()->assertSee('1 of 6 paid')->assertSee('20 Jan 2027');

        $this->pay($credit, 5000, '2026-12-16');
        $this->assertNull($this->next($credit));
        $this->get(route('friends.show', $this->friend))->assertDontSee('of 6 paid');
    }

    public function test_it_is_in_coming_up_until_it_is_paid(): void
    {
        $credit = $this->credit(['amount' => 1500]);
        $debt = $this->credit(['type' => 'debt', 'description' => 'Bike loan', 'monthly_amount' => 700, 'monthly_day' => 31]);

        $page = $this->get(route('coming-up.index'))->assertOk()->assertSee('Ravi: Phone')->assertSee('Ravi: Bike loan');
        $this->assertSame([1000.0, 700.0], [$page->viewData('to_pay'), $page->viewData('to_receive')]);
        $this->assertSame('2026-12-31', $this->next($debt));

        // The last part is only what is left
        $this->pay($credit, 1000, '2026-12-16');
        $this->travelTo('2026-12-25');
        $this->assertSame(500.0, $this->get(route('coming-up.index'))->viewData('to_pay'));
    }

    public function test_set_later_on_an_old_entry_it_starts_after_today(): void
    {
        $credit = $this->credit(['date' => '2026-06-01', 'monthly_amount' => null, 'monthly_day' => null]);
        $this->assertNull($this->next($credit));

        $this->put(route('credits.update', $credit), $this->fields(['date' => '2026-06-01', 'monthly_day' => 5]))->assertSessionHasNoErrors();
        $this->assertSame('2027-01-05', $this->next($credit));

        // Screens without the fields leave it; empty fields remove it
        $this->put(route('credits.update', $credit), collect($this->fields(['date' => '2026-06-01']))->except(['monthly_amount', 'monthly_day'])->all())->assertSessionHasNoErrors();
        $this->assertSame('2027-01-05', $this->next($credit));
        $this->put(route('credits.update', $credit), $this->fields(['date' => '2026-06-01', 'monthly_amount' => '', 'monthly_day' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->next($credit));
    }

    public function test_amount_and_day_go_together(): void
    {
        $this->post(route('credits.store'), $this->fields(['monthly_day' => '']))->assertSessionHasErrors('monthly_day');
        $this->post(route('credits.store'), $this->fields(['monthly_amount' => '']))->assertSessionHasErrors('monthly_amount');
        $this->post(route('credits.store'), $this->fields(['monthly_day' => 32]))->assertSessionHasErrors('monthly_day');
        $this->assertSame(0, CreditDebt::query()->count());
    }
}
