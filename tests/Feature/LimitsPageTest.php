<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Role;
use App\Models\SpendingLimit;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\SpendingLimitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Limits for every or only one month, week or day, what comes next, and how earlier ones went.
 */
class LimitsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private SpendingLimitService $limits;

    protected function setUp(): void
    {
        parent::setUp();

        // A Thursday: the week started on 14 Dec
        Carbon::setTestNow('2026-12-17 20:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
        $this->limits = app(SpendingLimitService::class);
    }

    private function spend(string $date, float $amount): Expense
    {
        $category = ExpenseCategory::firstOrCreate(['name' => 'Eating out', 'user_id' => $this->user->id]);

        return Expense::create(['user_id' => $this->user->id, 'category_id' => $category->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => $date, 'time' => '10:00', 'description' => 'Dinner', 'payment_method' => 'Cash']);
    }

    /**
     * @param  array<string, mixed>  $limit
     */
    private function setLimit(array $limit): void
    {
        $this->save([$limit])->assertSessionHasNoErrors();
    }

    /**
     * Rows as Settings sends them. A known limit that is not among them is removed.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $known
     */
    private function save(array $rows, array $known = []): TestResponse
    {
        return $this->post(route('limits.store'), [
            'limits' => ['normal' => array_map(fn (array $row): array => ['period' => 'month', 'repeats' => 'every', ...$row], $rows)],
            'known' => $known,
        ]);
    }

    /**
     * @return list<array{0: string, 1: bool, 2: ?float}>
     */
    private function rows(): array
    {
        return $this->limits->rows($this->user->id, 'normal')->map(fn (SpendingLimit $limit): array => [$limit->starts_on->toDateString(), $limit->is_single, $limit->amount])->all();
    }

    private function limitNow(string $period = 'month'): ?float
    {
        return $this->limits->status($this->user->id)->firstWhere('period', $period)['limit'] ?? null;
    }

    public function test_only_one_month_replaces_the_usual_limit_for_that_month(): void
    {
        $this->setLimit(['amount' => 5000]);
        $this->setLimit(['repeats' => 'one', 'month' => '2026-12', 'amount' => 8000]);
        $this->spend('2026-12-05', 6500);
        $this->assertSame(1500.0, $this->limits->status($this->user->id)->sole()['left']);

        Carbon::setTestNow('2027-01-03 10:00:00');
        $this->assertSame(5000.0, $this->limitNow());
        $this->assertSame([['January 2027', 5000.0], ['December 2026', 8000.0]], $this->limits->history($this->user->id, 'normal', 0, 'month')->map(fn (array $row): array => [$row['name'], $row['limit']])->all());
    }

    public function test_only_one_week_and_one_day(): void
    {
        $this->setLimit(['period' => 'week', 'repeats' => 'one', 'date' => '2026-12-20', 'amount' => 700]);
        $this->setLimit(['period' => 'day', 'amount' => 300]);
        $this->setLimit(['period' => 'day', 'repeats' => 'one', 'date' => '2026-12-25', 'amount' => 1000]);
        $this->assertSame([700.0, 300.0], [$this->limitNow('week'), $this->limitNow('day')]);

        Carbon::setTestNow('2026-12-25 10:00:00');
        $this->assertSame([null, 1000.0], [$this->limitNow('week'), $this->limitNow('day')]);
        Carbon::setTestNow('2026-12-26 10:00:00');
        $this->assertSame(300.0, $this->limitNow('day'));
    }

    public function test_another_month_has_its_own_row_and_can_be_without_a_limit(): void
    {
        $this->setLimit(['amount' => 5000]);
        $this->setLimit(['repeats' => 'one', 'month' => '2027-01', 'amount' => 8000]);
        $this->assertSame([['2026-12-01', false, 5000.0], ['2027-01-01', true, 8000.0]], $this->rows());
        $this->assertSame(5000.0, $this->limitNow());

        // No amount for only one month: no limit then
        $this->setLimit(['repeats' => 'one', 'month' => '2027-01', 'amount' => '']);
        $this->assertSame([['2026-12-01', false, 5000.0], ['2027-01-01', true, null]], $this->rows());
        Carbon::setTestNow('2027-01-03 10:00:00');
        $this->assertNull($this->limitNow());
        Carbon::setTestNow('2027-02-03 10:00:00');
        $this->assertSame([5000.0, 1], [$this->limitNow(), count($this->rows())]);
    }

    public function test_all_rows_are_saved_at_once_and_only_changes_count(): void
    {
        $this->setLimit(['amount' => 5000]);
        $this->setLimit(['period' => 'day', 'amount' => 300]);
        $this->setLimit(['period' => 'week', 'repeats' => 'one', 'date' => '2026-12-18', 'amount' => 900]);
        Carbon::setTestNow('2026-12-18 09:00:00');
        $known = SpendingLimit::pluck('id')->all();

        // The month stays, the day changes, the week goes and a new one comes
        $this->save([['amount' => 5000], ['period' => 'day', 'amount' => 350], ['period' => 'week', 'amount' => 1000]], $known)
            ->assertSessionHasNoErrors()->assertRedirect(route('settings.index').'#choices');
        $this->assertSame([['2026-12-01', false, 5000.0], ['2026-12-14', false, 1000.0], ['2026-12-18', false, 350.0]], $this->rows());
        $this->assertSame([350.0, 300.0], $this->limits->history($this->user->id, 'normal', 0, 'day')->pluck('limit')->take(2)->all());

        // One added in another window since then is not lost
        $this->save([], $known)->assertSessionHasNoErrors();
        $this->assertSame([['2026-12-14', false, 1000.0], ['2026-12-18', false, 350.0]], $this->rows());
    }

    public function test_settings_show_the_rows_and_the_limits_page_only_what_is_left_and_the_history(): void
    {
        $this->setLimit(['amount' => 5000]);
        $this->setLimit(['repeats' => 'one', 'month' => '2027-01', 'amount' => 8000]);
        $this->get(route('settings.index'))->assertOk()
            ->assertSee('name="limits[normal][0][amount]"', false)->assertSee('name="limits[normal][1][month]"', false)->assertSee('name="known[]"', false)
            ->assertSee('name="limits[personal][__row__][amount]"', false);
        $this->get(route('limits.index'))->assertOk()->assertSeeInOrder(['Set limits', 'Left now', '₹5,000', 'History'])->assertDontSee('limits[normal]', false)->assertDontSee('₹8,000');

        // Refused: what was typed is still there
        $this->from(route('settings.index'))->save([['amount' => 4321], ['amount' => 1]], SpendingLimit::pluck('id')->all())->assertSessionHasErrors(['limits.normal.1.period' => 'This limit is already above.']);
        $this->get(route('settings.index'))->assertSee('value="4321"', false);
        $this->assertSame(5000.0, $this->limitNow());
    }

    public function test_earlier_months_keep_the_limit_they_had(): void
    {
        $this->setLimit(['amount' => 5000]);
        Carbon::setTestNow('2027-01-10 10:00:00');
        $this->setLimit(['amount' => 6000]);
        Carbon::setTestNow('2027-02-10 10:00:00');
        $this->save([], SpendingLimit::pluck('id')->all())->assertSessionHasNoErrors();

        $this->assertNull($this->limitNow());
        $history = fn (): array => $this->limits->history($this->user->id, 'normal', 0, 'month')->pluck('limit', 'name')->all();
        $this->assertSame(['February 2027' => null, 'January 2027' => 6000.0, 'December 2026' => 5000.0], $history());

        // Removed in the month it was changed: the old amount does not come back
        $this->setLimit(['amount' => 7000]);
        $this->save([], SpendingLimit::pluck('id')->all());
        $this->assertNull($history()['February 2027']);
    }

    public function test_the_history_follows_an_expense_with_an_old_date(): void
    {
        SpendingLimit::factory()->for($this->user)->create(['starts_on' => '2026-11-01', 'amount' => 5000]);
        $this->spend('2026-11-10', 4900);
        $late = $this->spend('2026-11-30', 300);
        $november = fn (): float => $this->limits->history($this->user->id, 'normal', 0, 'month')->firstWhere('name', 'November 2026')['left'];
        $this->assertSame(-200.0, $november());
        $this->get(route('limits.index'))->assertOk()->assertSee('₹200 over');

        $late->update(['date' => '2026-12-01']);
        $this->assertSame(100.0, $november());
        foreach (['week', 'day'] as $period) {
            $this->get(route('limits.index', ['period' => $period, 'category' => $late->category_id]))->assertOk();
        }
    }

    public function test_a_time_that_is_over_cannot_be_picked(): void
    {
        $limit = ['repeats' => 'one', 'amount' => 5];
        $this->save([[...$limit, 'month' => '2026-11']])->assertSessionHasErrors('limits.normal.0.month');
        $this->save([$limit])->assertSessionHasErrors(['limits.normal.0.month' => 'Pick the month.']);
        $this->save([[...$limit, 'period' => 'week', 'date' => '2026-12-13']])->assertSessionHasErrors('limits.normal.0.date');
        $this->save([[...$limit, 'period' => 'week', 'date' => '2026-12-14']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('spending_limits', 1);
    }

    public function test_the_hub_shows_how_last_week_went_until_it_is_closed(): void
    {
        SpendingLimit::factory()->for($this->user)->create(['period' => 'week', 'starts_on' => '2026-12-07', 'amount' => 1000]);
        $this->spend('2026-12-12', 1200);
        $this->get(route('finance.index'))->assertOk()->assertSee('Normal expenses last week: ₹200.00 over');
        $this->get(route('finance.index', ['view' => 'personal']))->assertOk()->assertDontSee('expenses last week');

        $this->post(route('limits.seen'), ['key' => 'normal-week-2026-12-07'])->assertSessionHasNoErrors();
        $this->get(route('finance.index'))->assertOk()->assertDontSee('expenses last week');
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Normal limit', 'This week', '₹1,000.00 left']);
    }

    public function test_saved_limits_are_copied_to_the_new_table(): void
    {
        UserSetting::setFor($this->user->id, 'normal_limits', ['month' => 5000, 'day' => 300]);
        UserSetting::setFor($this->user->id, 'category_limits', ['normal' => [], 'personal' => ['4' => 1500]]);
        Schema::drop('spending_limits');
        (require database_path('migrations/2026_12_19_085048_create_spending_limits_table.php'))->up();

        $this->assertSame([5000.0, 300.0], $this->limits->status($this->user->id)->pluck('limit')->all());
        $this->assertDatabaseHas('spending_limits', ['user_id' => $this->user->id, 'book' => 'personal', 'category_id' => 4, 'period' => 'month', 'amount' => 1500]);
        $this->assertDatabaseCount('spending_limits', 3);
    }

    #[DataProvider('greetings')]
    public function test_the_greeting_follows_the_clock_in_india(string $time, string $greeting): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        Carbon::setTestNow(Carbon::parse("2026-12-17 {$time}", 'Asia/Kolkata'));
        $this->get(route('dashboard'))->assertOk()->assertSee("{$greeting}, {$this->user->name}");
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function greetings(): array
    {
        return [
            'late at night' => ['03:59', 'Hello'],
            'early' => ['04:00', 'Good Morning'],
            'before noon' => ['11:59', 'Good Morning'],
            'noon' => ['12:00', 'Good Afternoon'],
            'four' => ['16:00', 'Good Evening'],
            'before eight' => ['19:59', 'Good Evening'],
            'eight' => ['20:00', 'Hello'],
        ];
    }

    public function test_the_register_has_rows_by_payment_type(): void
    {
        $this->spend('2026-12-10', 120);
        $this->get(route('daily-balances.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Show by payment type')
            ->assertSee('data-type-row="UPI"', false)
            ->assertSee('data-type-row="Cash"', false)
            ->assertSeeInOrder(['data-type-total="Cash"', '-₹120.00'], false);
    }
}
