<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\MoneyBack;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyRegisterService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OldEntryFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-11 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->create(['name' => 'Admin', 'display_name' => 'Admin']));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function expense(User $user, float $amount, string $date, string $method = 'Cash', array $extra = []): Expense
    {
        return Expense::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'gst_amount' => 0,
            'date' => $date,
            'time' => '10:00',
            'description' => 'Xerox',
            'payment_method' => $method,
            'paid_by' => 'Me',
            'paid_by_type' => 'me',
            ...$extra,
        ]);
    }

    private function income(User $user, float $amount, string $date, string $source, string $method = 'Cash'): Income
    {
        return Income::create(['user_id' => $user->id, 'amount' => $amount, 'source' => $source, 'date' => $date, 'time' => '18:00', 'payment_method' => $method]);
    }

    private function cashCarry(User $user): float
    {
        return app(DailyRegisterService::class)->getRegisterForDate($user, '2026-12-11')['categories']['Cash']['carry_forward'];
    }

    public function test_the_screen_lists_change_incomes_and_voluntary_expenses(): void
    {
        $user = $this->user();
        $this->income($user, 50, '2026-12-07', 'Change');
        $this->income($user, 200, '2026-12-08', 'Friend Returned Money');
        $this->income($user, 5000, '2026-12-01', 'Salary');
        $this->expense($user, 300, '2026-12-07', 'Cash', ['description' => 'Notes']);
        $this->expense($user, 20, '2026-12-09', 'Cash', ['description' => 'Returned to dad', 'is_voluntary' => true]);

        $this->actingAs($user)->get(route('old-entries.index'))
            ->assertOk()
            ->assertSeeText('#1 Change')
            ->assertSeeText('Friend Returned Money')
            ->assertDontSeeText('#3 Salary')
            ->assertSeeText('Returned to dad');
        $this->actingAs($user)->get(route('settings.index'))->assertOk()->assertSeeText('Fix old entries');
    }

    public function test_change_income_becomes_change_on_the_purchase_and_can_be_undone(): void
    {
        $user = $this->user();
        $purchase = $this->expense($user, 300, '2026-12-07', 'Cash', ['description' => 'Notes']);
        $change = $this->income($user, 50, '2026-12-07', 'Change');
        $otherExpense = $this->expense($user, 30, '2026-12-08');
        IncomeExpenseTally::create(['user_id' => $user->id, 'income_id' => $change->id, 'expense_id' => $otherExpense->id, 'allocated_amount' => 30]);
        $carryBefore = $this->cashCarry($user);
        $pair = ['mode' => 'change', 'income_id' => $change->id, 'expense_id' => $purchase->id];

        $this->actingAs($user)->get(route('old-entries.preview', $pair))
            ->assertOk()
            ->assertSeeText('Cash register closing stays the same')
            ->assertSeeText('change ₹50.00 → cost ₹250.00');
        $this->assertEquals(300.0, (float) $purchase->fresh()->amount);

        $this->actingAs($user)->post(route('old-entries.convert'), $pair)->assertRedirect(route('old-entries.index'));

        $this->assertEquals(250.0, (float) $purchase->fresh()->amount);
        $this->assertEquals(50.0, $purchase->fresh()->changeReceived());
        $this->assertSoftDeleted('incomes', ['id' => $change->id]);
        $this->assertDatabaseCount('income_expense_tallies', 0);
        $this->assertEquals($carryBefore, $this->cashCarry($user));

        $log = AuditLog::query()->where('module', 'old_entry_fix')->firstOrFail();
        $this->actingAs($user)->post(route('old-entries.undo', $log))->assertSessionHasNoErrors();

        $this->assertEquals(300.0, (float) $purchase->fresh()->amount);
        $this->assertNull($purchase->fresh()->change_received);
        $this->assertNotSoftDeleted('incomes', ['id' => $change->id]);
        $this->assertDatabaseHas('income_expense_tallies', ['income_id' => $change->id, 'allocated_amount' => 30]);
        $this->assertEquals($carryBefore, $this->cashCarry($user));

        // Undo works once
        $this->actingAs($user)->post(route('old-entries.undo', $log->fresh()))->assertSessionHasErrors('log');
    }

    public function test_returned_money_income_becomes_paid_back_on_an_earlier_expense(): void
    {
        $user = $this->user();
        $xerox = $this->expense($user, 260, '2026-12-03', 'UPI');
        $returned = $this->income($user, 200, '2026-12-08', 'Friend Returned Money', 'UPI');
        $upiBefore = app(DailyRegisterService::class)->getRegisterForDate($user, '2026-12-11')['categories']['UPI']['carry_forward'];

        $this->actingAs($user)->post(route('old-entries.convert'), ['mode' => 'paid_back', 'income_id' => $returned->id, 'expense_id' => $xerox->id])
            ->assertSessionHasNoErrors();

        $this->assertEquals(60.0, $xerox->fresh()->netAmount());
        $this->assertSame('paid_back', MoneyBack::query()->firstOrFail()->kind);
        $this->assertSame('2026-12-08', MoneyBack::query()->firstOrFail()->date->toDateString());
        $this->assertEquals($upiBefore, app(DailyRegisterService::class)->getRegisterForDate($user, '2026-12-11')['categories']['UPI']['carry_forward']);
    }

    public function test_voluntary_expense_becomes_given_back_on_the_income(): void
    {
        $user = $this->user();
        $fromDad = $this->income($user, 50, '2026-12-05', 'From dad for snacks');
        $handedBack = $this->expense($user, 20, '2026-12-06', 'Cash', ['description' => 'Returned to dad', 'is_voluntary' => true]);
        $carryBefore = $this->cashCarry($user);

        $this->actingAs($user)->post(route('old-entries.convert'), ['mode' => 'given_back', 'income_id' => $fromDad->id, 'expense_id' => $handedBack->id])
            ->assertSessionHasNoErrors();

        $this->assertEquals(30.0, $fromDad->fresh()->netAmount());
        $this->assertSoftDeleted('expenses', ['id' => $handedBack->id]);
        $this->assertEquals($carryBefore, $this->cashCarry($user));

        $this->actingAs($user)->post(route('old-entries.undo', AuditLog::query()->where('module', 'old_entry_fix')->firstOrFail()));
        $this->assertNotSoftDeleted('expenses', ['id' => $handedBack->id]);
        $this->assertDatabaseCount('money_backs', 0);
    }

    public function test_conversions_that_do_not_fit_are_refused(): void
    {
        $user = $this->user();
        $purchase = $this->expense($user, 300, '2026-12-07');
        $laterChange = $this->income($user, 50, '2026-12-08', 'Change');
        $tooBig = $this->income($user, 400, '2026-12-08', 'Friend Returned Money');

        $this->actingAs($user)->post(route('old-entries.convert'), ['mode' => 'change', 'income_id' => $laterChange->id, 'expense_id' => $purchase->id])
            ->assertSessionHasErrors('mode');
        $this->actingAs($user)->post(route('old-entries.convert'), ['mode' => 'refund', 'income_id' => $tooBig->id, 'expense_id' => $purchase->id])
            ->assertSessionHasErrors('mode');

        $this->assertEquals(300.0, (float) $purchase->fresh()->amount);
        $this->assertDatabaseCount('money_backs', 0);
        $this->assertSame(0, Income::onlyTrashed()->count());
    }

    public function test_another_users_entries_cannot_be_converted(): void
    {
        $owner = $this->user();
        $purchase = $this->expense($owner, 300, '2026-12-07');
        $change = $this->income($owner, 50, '2026-12-07', 'Change');

        $this->actingAs(User::factory()->create())
            ->post(route('old-entries.convert'), ['mode' => 'change', 'income_id' => $change->id, 'expense_id' => $purchase->id])
            ->assertNotFound();
    }
}
