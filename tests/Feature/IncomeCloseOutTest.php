<?php

namespace Tests\Feature;

use App\Models\DailyBalance;
use App\Models\Expense;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\MoneyBack;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyRegisterService;
use App\Services\IncomeCloseOutService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncomeCloseOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-12 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function adminUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    private function income(User $user, float $amount, string $date, string $method = 'Cash', string $tallyMode = 'tally_current', string $source = 'Pocket money'): Income
    {
        return Income::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'source' => $source,
            'date' => $date,
            'payment_method' => $method,
            'tally_mode' => $tallyMode,
        ]);
    }

    private function expense(User $user, float $amount, string $date, string $method = 'Cash', array $extra = []): Expense
    {
        return Expense::create(array_merge([
            'user_id' => $user->id,
            'amount' => $amount,
            'date' => $date,
            'description' => 'Spend '.$amount,
            'payment_method' => $method,
        ], $extra));
    }

    private function tally(User $user, Income $income, Expense $expense, float $amount): IncomeExpenseTally
    {
        return IncomeExpenseTally::create([
            'user_id' => $user->id,
            'income_id' => $income->id,
            'expense_id' => $expense->id,
            'allocated_amount' => $amount,
        ]);
    }

    private function closeOut(): IncomeCloseOutService
    {
        return app(IncomeCloseOutService::class);
    }

    private function setPeriod(int $days): void
    {
        $this->closeOut()->savePeriodDays($days);
    }

    /**
     * Every day's opening, closing and carry forward per method, computed fresh.
     *
     * @return array<string, array<string, array{opening: float, closing: float, carry_forward: float, adjustment: float}>>
     */
    private function registerSnapshot(User $user, string $from = '2026-10-01', string $to = '2026-12-12'): array
    {
        $range = app()->build(DailyRegisterService::class)->computeRange($user, Carbon::parse($from), Carbon::parse($to));

        return collect($range['days'])->map(fn (array $day): array => collect($day['categories'])->map(fn (array $cat): array => [
            'opening' => $cat['opening'],
            'closing' => $cat['closing'],
            'carry_forward' => $cat['carry_forward'],
            'adjustment' => $cat['adjustment'],
        ])->all())->all();
    }

    /**
     * A mix of everything the register and totals read: tallies, separate income,
     * money back, a settled expense and a saved adjustment.
     *
     * @return array{income: Income, partly: Income, separate: Income}
     */
    private function seedLedger(User $user): array
    {
        $income = $this->income($user, 5000, '2026-10-01');
        $partly = $this->income($user, 1200, '2026-11-20', 'UPI');
        $separate = $this->income($user, 800, '2026-11-25', 'Cash', 'separate');
        Income::create(['user_id' => $user->id, 'amount' => 300, 'source' => 'Gift', 'date' => '2026-12-02', 'payment_method' => 'Cash', 'keep_separate' => true]);

        $tea = $this->expense($user, 620, '2026-10-05');
        $books = $this->expense($user, 900, '2026-11-22', 'UPI');
        $this->expense($user, 260, '2026-11-11', 'Cash', ['is_closed' => true]);
        $this->expense($user, 150, '2026-12-03', 'UPI', ['change_received' => 50]);
        $this->tally($user, $income, $tea, 620);
        $this->tally($user, $partly, $books, 900);

        MoneyBack::create(['user_id' => $user->id, 'kind' => MoneyBack::KIND_GIVEN_BACK, 'income_id' => $partly->id, 'amount' => 100, 'payment_method' => 'UPI', 'date' => '2026-11-21']);
        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-12-05',
            'categories_data' => ['Cash' => ['opening' => 0, 'adjustment' => -180, 'adjustment_note' => 'Count off after trip', 'closing' => 0]],
        ]);

        return ['income' => $income, 'partly' => $partly, 'separate' => $separate];
    }

    public function test_settings_saves_the_close_after_period_and_refuses_other_values(): void
    {
        $user = $this->adminUser();

        $this->actingAs($user)->post(route('settings.income-close-out'), ['income_close_after_days' => 60])
            ->assertRedirect(route('settings.index').'#income');
        $this->assertSame(60, $this->closeOut()->periodDays());

        $this->actingAs($user)->post(route('settings.income-close-out'), ['income_close_after_days' => 45])
            ->assertSessionHasErrors('income_close_after_days');
        $this->assertSame(60, $this->closeOut()->periodDays());

        $this->actingAs($user)->get(route('settings.index'))->assertOk()->assertSee('Close income after');
    }

    public function test_income_past_the_period_with_money_left_counts_as_closed_unaccounted(): void
    {
        $user = $this->adminUser();
        $old = $this->income($user, 5000, '2026-10-01');
        $young = $this->income($user, 2000, '2026-12-02');
        $standalone = $this->income($user, 900, '2026-09-01', 'Cash', 'separate');
        $fullyTallied = $this->income($user, 100, '2026-09-01');
        $this->tally($user, $fullyTallied, $this->expense($user, 100, '2026-09-02'), 100);

        $this->assertSame('open', $this->closeOut()->stateOf($old)['state'], 'Off by default');

        $this->setPeriod(60);
        $state = $this->closeOut()->stateOf($old);
        $this->assertSame('closed', $state['state']);
        $this->assertSame(Income::OUTCOME_UNACCOUNTED, $state['outcome']);
        $this->assertTrue($state['is_auto']);
        $this->assertSame('2026-11-30', $state['closes_on']->toDateString());

        $youngState = $this->closeOut()->stateOf($young);
        $this->assertSame('open', $youngState['state']);
        $this->assertSame(50, $youngState['days_left']);
        $this->assertSame('open', $this->closeOut()->stateOf($standalone)['state']);
        $this->assertSame('tallied', $this->closeOut()->stateOf($fullyTallied)['state']);

        // Nothing was written: turning it Off opens the income again
        $this->assertNull($old->fresh()->closed_at);
        $this->setPeriod(0);
        $this->assertSame('open', $this->closeOut()->stateOf($old->fresh())['state']);
    }

    public function test_closed_income_refuses_tally_and_untally_until_reopened(): void
    {
        $user = $this->adminUser();
        $income = $this->income($user, 5000, '2026-10-01');
        $tallied = $this->tally($user, $income, $this->expense($user, 600, '2026-10-02'), 600);
        $other = $this->expense($user, 400, '2026-10-03');
        $this->setPeriod(30);

        $this->actingAs($user)->post(route('income.tally', $income), ['expense_ids' => [$other->id]])
            ->assertSessionHasErrors('expense_ids');
        $this->actingAs($user)->delete(route('income.untally', [$income, $tallied]))->assertSessionHas('error');
        $this->assertSame(1, IncomeExpenseTally::count());

        $this->actingAs($user)->get(route('income.show', $income))->assertOk()
            ->assertSee('Closed · Unaccounted')
            ->assertSee('This income is closed.')
            ->assertDontSee('Attach Selected Expenses');

        $this->actingAs($user)->post(route('income.reopen', $income))->assertSessionHas('success');
        $income->refresh();
        $this->assertNotNull($income->reopened_at);
        $this->assertSame('open', $this->closeOut()->stateOf($income)['state'], 'A reopened income does not auto-close again');

        $this->actingAs($user)->post(route('income.tally', $income), ['expense_ids' => [$other->id]])->assertSessionHasNoErrors();
        $this->assertSame(1000.0, $income->fresh()->talliedAmount());
    }

    public function test_close_as_kept_or_unaccounted_without_adjustment_never_touches_the_register(): void
    {
        $user = $this->adminUser();
        $ledger = $this->seedLedger($user);
        $before = $this->registerSnapshot($user);
        $balancesBefore = DailyBalance::query()->orderBy('id')->get()->toArray();

        $this->actingAs($user)->post(route('income.close', $ledger['income']), [
            'outcome' => 'kept', 'note' => 'Still in wallet',
            // Off means not saved: Kept ignores any adjustment fields
            'adjustment' => 'add', 'adjustment_date' => '2026-12-12',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('income.close', $ledger['partly']), [
            'outcome' => 'unaccounted', 'adjustment' => 'link', 'adjustment_date' => '2026-12-05',
        ])->assertSessionHasErrors('adjustment_date');
        $this->actingAs($user)->post(route('income.close', $ledger['partly']), ['outcome' => 'unaccounted'])->assertSessionHasNoErrors();

        $kept = $ledger['income']->fresh();
        $this->assertSame(Income::OUTCOME_KEPT, $kept->close_outcome);
        $this->assertSame('Still in wallet', $kept->close_note);
        $this->assertNull($kept->close_adjustment_date);
        $this->assertNull($kept->close_adjustment_amount);
        $this->assertSame(Income::OUTCOME_UNACCOUNTED, $ledger['partly']->fresh()->close_outcome);

        $this->assertSame($before, $this->registerSnapshot($user));
        $this->assertSame($balancesBefore, DailyBalance::query()->orderBy('id')->get()->toArray());
    }

    public function test_unaccounted_can_link_an_existing_adjustment_without_changing_it(): void
    {
        $user = $this->adminUser();
        $ledger = $this->seedLedger($user);
        $before = $this->registerSnapshot($user);

        $this->assertSame([['date' => '2026-12-05', 'amount' => -180.0, 'note' => 'Count off after trip']], $this->closeOut()->linkableAdjustments($user, $ledger['income'])->all());

        $this->actingAs($user)->post(route('income.close', $ledger['income']), [
            'outcome' => 'unaccounted', 'adjustment' => 'link', 'adjustment_date' => '2026-12-05',
        ])->assertSessionHasNoErrors();

        $closed = $ledger['income']->fresh();
        $this->assertSame('2026-12-05', $closed->close_adjustment_date->toDateString());
        $this->assertNull($closed->close_adjustment_amount);
        $this->assertSame($before, $this->registerSnapshot($user));

        // Reopening a linked close leaves the register alone too
        $this->actingAs($user)->post(route('income.reopen', $closed))->assertSessionHas('success');
        $this->assertSame($before, $this->registerSnapshot($user));
    }

    public function test_add_adjustment_takes_the_leftover_off_that_day_only_and_reopen_puts_it_back(): void
    {
        $user = $this->adminUser();
        $ledger = $this->seedLedger($user);
        $before = $this->registerSnapshot($user);
        $left = $ledger['income']->untalliedAmount();
        $this->assertSame(4380.0, $left);

        // Adds to the existing -180 on 5 Dec and keeps its note
        $this->actingAs($user)->post(route('income.close', $ledger['income']), [
            'outcome' => 'unaccounted', 'adjustment' => 'add', 'adjustment_date' => '2026-12-05',
        ])->assertSessionHasNoErrors();

        $closed = $ledger['income']->fresh();
        $this->assertSame(-4380.0, (float) $closed->close_adjustment_amount);
        $cash = DailyBalance::whereDate('record_date', '2026-12-05')->first()->categories_data['Cash'];
        $this->assertSame(-4560.0, (float) $cash['adjustment']);
        $this->assertSame('Count off after trip; Unaccounted: Pocket money (income #'.$closed->id.')', $cash['adjustment_note']);

        $after = $this->registerSnapshot($user);
        foreach ($before as $date => $methods) {
            $shift = $date >= '2026-12-05' ? -4380.0 : 0.0;
            $this->assertEqualsWithDelta($methods['Cash']['closing'] + $shift, $after[$date]['Cash']['closing'], 0.001, "Cash closing on {$date}");
            $this->assertSame($methods['UPI'], $after[$date]['UPI'], "UPI on {$date} unchanged");
        }

        $this->actingAs($user)->post(route('income.reopen', $closed))->assertSessionHas('success');
        $this->assertSame($before, $this->registerSnapshot($user));
        $cash = DailyBalance::whereDate('record_date', '2026-12-05')->first()->categories_data['Cash'];
        $this->assertSame(-180.0, (float) $cash['adjustment']);
        $this->assertSame('Count off after trip', $cash['adjustment_note']);
        $this->assertNull($ledger['income']->fresh()->close_adjustment_amount);
    }

    public function test_add_adjustment_on_a_day_without_a_saved_record_creates_only_that_adjustment(): void
    {
        $user = $this->adminUser();
        $income = $this->income($user, 1000, '2026-12-01');
        $this->expense($user, 250, '2026-12-08');
        $this->income($user, 400, '2026-12-10', 'UPI', 'separate');
        $before = $this->registerSnapshot($user);

        $this->actingAs($user)->post(route('income.close', $income), [
            'outcome' => 'unaccounted', 'adjustment' => 'add', 'adjustment_date' => '2026-12-09',
        ])->assertSessionHasNoErrors();

        $after = $this->registerSnapshot($user);
        foreach ($before as $date => $methods) {
            $this->assertSame($methods['Cash']['opening'] + ($date > '2026-12-09' ? -1000.0 : 0.0), $after[$date]['Cash']['opening'], "Cash opening on {$date}");
            $this->assertSame($methods['UPI'], $after[$date]['UPI']);
        }

        $this->actingAs($user)->post(route('income.reopen', $income));
        $this->assertSame($before, $this->registerSnapshot($user));
    }

    public function test_add_adjustment_is_refused_outside_its_safe_days_and_methods(): void
    {
        $user = $this->adminUser();
        $income = $this->income($user, 1000, '2026-10-01');
        $before = $this->registerSnapshot($user);

        foreach (['2026-11-30', '2026-12-13'] as $date) {
            $this->actingAs($user)->post(route('income.close', $income), ['outcome' => 'unaccounted', 'adjustment' => 'add', 'adjustment_date' => $date])
                ->assertSessionHasErrors('adjustment_date');
        }

        DailyBalance::create([
            'user_id' => $user->id,
            'record_date' => '2026-12-06',
            'categories_data' => ['Cash' => ['opening' => 0, 'adjustment' => 0, 'closing' => 999, 'is_closing_manual' => true]],
        ]);
        $before = $this->registerSnapshot($user);
        $this->actingAs($user)->post(route('income.close', $income), ['outcome' => 'unaccounted', 'adjustment' => 'add', 'adjustment_date' => '2026-12-06'])
            ->assertSessionHasErrors('adjustment_date');

        $card = $this->income($user, 500, '2026-10-01', 'Credit Card');
        $this->actingAs($user)->post(route('income.close', $card), ['outcome' => 'unaccounted', 'adjustment' => 'add', 'adjustment_date' => '2026-12-12'])
            ->assertSessionHasErrors('adjustment');

        $this->assertNull($income->fresh()->closed_at);
        $this->assertNull($card->fresh()->closed_at);
        $this->assertSame($before, $this->registerSnapshot($user));
    }

    public function test_auto_closed_income_can_be_marked_kept_and_a_closed_one_must_be_reopened_first(): void
    {
        $user = $this->adminUser();
        $income = $this->income($user, 1000, '2026-09-01');
        $this->setPeriod(30);

        $this->actingAs($user)->post(route('income.close', $income), ['outcome' => 'kept'])->assertSessionHasNoErrors();
        $this->assertFalse($this->closeOut()->stateOf($income->fresh())['is_auto']);
        $this->assertSame(Income::OUTCOME_KEPT, $this->closeOut()->stateOf($income->fresh())['outcome']);

        $this->actingAs($user)->post(route('income.close', $income), ['outcome' => 'unaccounted'])->assertSessionHasErrors('outcome');
    }

    public function test_income_list_filters_open_and_closed_and_keeps_its_total(): void
    {
        $user = $this->adminUser();
        $ledger = $this->seedLedger($user);
        $totalBefore = $this->actingAs($user)->get(route('income.index'))->viewData('totalAmount');

        $this->setPeriod(30);
        $response = $this->actingAs($user)->get(route('income.index'));
        $response->assertOk()->assertSee('Open (3)')->assertSee('Closed (1)')->assertSee('Closed · Unaccounted (auto, 30 days)');
        $this->assertSame($totalBefore, $response->viewData('totalAmount'));

        $closed = $this->actingAs($user)->get(route('income.index', ['status' => 'closed']));
        $this->assertSame([$ledger['income']->id], collect($closed->viewData('incomes')->items())->pluck('id')->all());
        $this->assertSame($totalBefore, $closed->viewData('totalAmount'));

        $open = $this->actingAs($user)->get(route('income.index', ['status' => 'open']));
        $openIds = collect($open->viewData('incomes')->items())->pluck('id')->all();
        $this->assertCount(3, $openIds);
        $this->assertNotContains($ledger['income']->id, $openIds);
    }

    public function test_totals_and_register_closings_are_identical_before_and_after_the_migration_and_close_out(): void
    {
        $user = $this->adminUser();
        $ledger = $this->seedLedger($user);
        $snapshot = fn (): array => [
            'register' => $this->registerSnapshot($user),
            'income_total' => $this->actingAs($user)->get(route('income.index'))->viewData('totalAmount'),
            'expense_page' => $this->actingAs($user)->get(route('expenses.index', ['period' => 'all']))->viewData('totalAmount'),
            'tallied' => Income::query()->orderBy('id')->get()->map(fn (Income $income): array => [$income->talliedAmount(), $income->untalliedAmount(), $income->netAmount()])->all(),
        ];
        $before = $snapshot();

        // Roll the migration back and forward again with the data in place
        $migration = require database_path('migrations/2026_12_12_070140_add_close_out_to_incomes_table.php');
        $migration->down();
        $this->assertSame($before['register'], $this->registerSnapshot($user));
        $migration->up();
        $this->assertSame($before, $snapshot());
        $this->assertSame(0, Income::query()->whereNotNull('closed_at')->orWhereNotNull('reopened_at')->count());

        // Auto-close, close as kept, close as unaccounted: nothing moves
        $this->setPeriod(30);
        $this->actingAs($user)->post(route('income.close', $ledger['partly']), ['outcome' => 'kept']);
        $this->actingAs($user)->post(route('income.close', $ledger['separate']), ['outcome' => 'unaccounted']);
        $this->assertSame('closed', $this->closeOut()->stateOf($ledger['income'])['state']);
        $this->assertSame($before, $snapshot());
    }
}
