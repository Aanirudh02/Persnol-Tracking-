<?php

namespace Tests\Feature;

use App\Models\CreditDebt;
use App\Models\CreditDebtPayment;
use App\Models\Expense;
use App\Models\Friend;
use App\Models\Income;
use App\Models\Role;
use App\Models\User;
use App\Services\CreditDebtLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every way a credit/debt link can break: deleting the credit/debt, a payment,
 * or the expense / income filed from it, editing a filed payment, and restoring from trash.
 */
class CreditDebtUnlinkTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin']);
        $this->user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function creditDebt(string $type = 'credit', float $amount = 1000, array $attributes = []): CreditDebt
    {
        $friend = Friend::firstOrCreate(['user_id' => $this->user->id, 'name' => 'Ravi'], ['role' => 'Friend']);

        $this->actingAs($this->user)->post(route('credits.store'), [
            'type' => $type,
            'friend_id' => $friend->id,
            'amount' => $amount,
            'date' => '2026-10-01',
            'payment_method' => 'UPI',
            ...$attributes,
        ])->assertSessionHasNoErrors();

        return CreditDebt::latest('id')->firstOrFail();
    }

    /**
     * A credit with one ₹400 UPI payment filed as an expense.
     *
     * @return array{0: CreditDebt, 1: CreditDebtPayment, 2: Expense}
     */
    private function creditWithFiledPayment(): array
    {
        $credit = $this->creditDebt();
        $this->actingAs($this->user)->post(route('credits.payments', $credit), [
            'amount' => 400, 'paid_on' => '2026-10-05', 'payment_method' => 'UPI', 'register_as_expense' => 1,
        ])->assertSessionHasNoErrors();

        $payment = $credit->payments()->firstOrFail();

        return [$credit, $payment, Expense::findOrFail($payment->expense_id)];
    }

    public function test_deleting_a_linked_expense_asks_first_and_deletes_nothing(): void
    {
        [$credit, , $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->from(route('expenses.index'))
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHas('link_choice', fn (array $choice) => $choice['field'] === 'credit_link_action'
                && collect($choice['choices'])->pluck('value')->all() === ['unlink', 'delete_payment']
                && $choice['action'] === route('expenses.destroy', $expense));

        $this->assertNotSoftDeleted($expense);
        $this->actingAs($this->user)->get(route('expenses.index'))->assertOk()->assertSee('link-choice-pending', false);
        $this->assertEquals(400.0, (float) $credit->fresh()->amount_paid);
    }

    public function test_unlink_keeps_the_payment_and_lets_it_be_filed_again_and_restore_relinks(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense), ['credit_link_action' => 'unlink'])->assertRedirect();

        $this->assertSoftDeleted($expense);
        $this->assertEquals(400.0, (float) $credit->fresh()->amount_paid);
        $this->assertNull($payment->fresh()->expense);
        $this->assertSame(0, $credit->linkedExpenses()->count());
        $this->actingAs($this->user)->get(route('credits.index', ['type' => 'credit']))
            ->assertOk()
            ->assertSee('Expense #'.$expense->id.' in trash')
            ->assertSee(route('credits.payments.register-expense', [$credit, $payment]));

        $this->actingAs($this->user)->post(route('expenses.restore', $expense))->assertRedirect();

        $this->assertSame($expense->id, $payment->fresh()->expense?->id);
        $this->assertSame(1, $credit->linkedExpenses()->count());
    }

    public function test_filing_again_then_restoring_the_old_expense_does_not_count_twice(): void
    {
        [$credit, $payment, $oldExpense] = $this->creditWithFiledPayment();
        $this->actingAs($this->user)->delete(route('expenses.destroy', $oldExpense), ['credit_link_action' => 'unlink']);

        $this->actingAs($this->user)->post(route('credits.payments.register-expense', [$credit, $payment->fresh()]))->assertRedirect();
        $newExpenseId = $payment->fresh()->expense_id;
        $this->assertNotSame($oldExpense->id, $newExpenseId);

        $this->actingAs($this->user)->post(route('expenses.restore', $oldExpense));

        $this->assertNull($oldExpense->fresh()->credit_debt_id);
        $this->assertSame([$newExpenseId], $credit->linkedExpenses()->pluck('id')->all());
    }

    public function test_deleting_expense_with_its_payment_reopens_the_balance_and_restore_stays_unlinked(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense), ['credit_link_action' => 'delete_payment'])->assertRedirect();

        $this->assertModelMissing($payment);
        $this->assertEquals(0.0, (float) $credit->fresh()->amount_paid);
        $this->assertEquals(1000.0, $credit->fresh()->remaining());
        $this->assertNull($expense->fresh()->credit_debt_id);

        $this->actingAs($this->user)->post(route('expenses.restore', $expense));
        $this->assertSame(0, $credit->linkedExpenses()->count());
    }

    public function test_permanently_deleting_a_linked_expense_clears_every_pointer(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();
        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense), ['credit_link_action' => 'unlink']);

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense), ['credit_link_action' => 'unlink', 'permanent' => 1])->assertRedirect();

        $this->assertModelMissing($expense);
        $this->assertNull($payment->fresh()->expense_id);
        $this->assertNull($credit->fresh()->linked_expense_id);
        $this->assertEquals(400.0, (float) $credit->fresh()->amount_paid);
    }

    public function test_deleting_the_expense_filed_from_a_new_debt_can_delete_the_debt_too(): void
    {
        $debt = $this->creditDebt('debt', 500, ['file_initial' => 1]);
        $expense = $debt->linkedExpenses()->firstOrFail();

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense))
            ->assertSessionHas('link_choice', fn (array $choice) => collect($choice['choices'])->pluck('value')->all() === ['unlink', 'delete_credit']);

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense), ['credit_link_action' => 'unlink']);
        $this->assertModelExists($debt);

        $this->actingAs($this->user)->post(route('expenses.restore', $expense));
        $this->assertSame(1, $debt->linkedExpenses()->count());

        $this->actingAs($this->user)->delete(route('expenses.destroy', $expense->fresh()), ['credit_link_action' => 'delete_credit'])->assertRedirect();
        $this->assertModelMissing($debt);
        $this->assertSoftDeleted($expense);
        $this->assertNull($expense->fresh()->credit_debt_id);
    }

    public function test_deleting_income_filed_from_a_debt_payment_asks_and_can_remove_the_payment(): void
    {
        $debt = $this->creditDebt('debt', 500);
        $this->actingAs($this->user)->post(route('credits.payments', $debt), [
            'amount' => 200, 'paid_on' => '2026-10-05', 'payment_method' => 'Cash', 'register_as_income' => 1,
        ]);
        $payment = $debt->payments()->firstOrFail();
        $income = Income::findOrFail($payment->income_id);

        $this->actingAs($this->user)->delete(route('income.destroy', $income))->assertSessionHas('link_choice');
        $this->assertNotSoftDeleted($income);

        $this->actingAs($this->user)->delete(route('income.destroy', $income), ['credit_link_action' => 'delete_payment'])->assertRedirect();
        $this->assertSoftDeleted($income);
        $this->assertModelMissing($payment);
        $this->assertEquals(0.0, (float) $debt->fresh()->amount_paid);
    }

    public function test_unlinked_expense_or_income_is_deleted_without_a_question(): void
    {
        $income = Income::create([
            'user_id' => $this->user->id, 'amount' => 50, 'source' => 'Gift', 'date' => '2026-10-02', 'payment_method' => 'Cash',
        ]);

        $this->actingAs($this->user)->delete(route('income.destroy', $income))->assertSessionMissing('link_choice');
        $this->assertSoftDeleted($income);
    }

    public function test_deleting_a_filed_payment_keeps_or_deletes_its_expense(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->delete(route('credits.payments.destroy', [$credit, $payment]), ['credit_link_action' => 'keep_record'])->assertRedirect();
        $this->assertModelMissing($payment);
        $this->assertNotSoftDeleted($expense);
        $this->assertNull($expense->fresh()->credit_debt_id);
        $this->assertNull($credit->fresh()->linked_expense_id);
        $this->assertEquals(0.0, (float) $credit->fresh()->amount_paid);

        $this->actingAs($this->user)->post(route('credits.payments', $credit), [
            'amount' => 300, 'paid_on' => '2026-10-06', 'payment_method' => 'Cash', 'register_as_expense' => 1,
        ]);
        $second = $credit->payments()->firstOrFail();
        $secondExpense = Expense::findOrFail($second->expense_id);

        $this->actingAs($this->user)->delete(route('credits.payments.destroy', [$credit, $second]), ['credit_link_action' => 'delete_record'])->assertRedirect();
        $this->assertModelMissing($second);
        $this->assertSoftDeleted($secondExpense);
        $this->assertNull($secondExpense->fresh()->credit_debt_id);
    }

    public function test_credits_page_offers_the_choices_for_deleting_a_filed_payment_and_the_credit(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->get(route('credits.index', ['type' => 'credit']))
            ->assertOk()
            ->assertSee('Also delete Expense #'.$expense->id)
            ->assertSee('Delete credit and linked records')
            ->assertSee('linked-sync-edit-payment-'.$payment->id, false);
    }

    public function test_deleting_a_credit_keeps_or_deletes_its_linked_records(): void
    {
        [$credit, , $expense] = $this->creditWithFiledPayment();
        $this->actingAs($this->user)->delete(route('credits.destroy', $credit), ['delete_linked_expense' => 0])->assertRedirect();
        $this->assertModelMissing($credit);
        $this->assertNotSoftDeleted($expense);
        $this->assertNull($expense->fresh()->credit_debt_id);
        $this->assertSame(0, CreditDebtPayment::count());

        [$second, , $secondExpense] = $this->creditWithFiledPayment();
        $this->actingAs($this->user)->delete(route('credits.destroy', $second), ['delete_linked_expense' => 1])->assertRedirect();
        $this->assertModelMissing($second);
        $this->assertSoftDeleted($secondExpense);
    }

    public function test_editing_a_filed_payment_copies_only_the_ticked_fields_to_its_expense(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->put(route('credits.payments.update', [$credit, $payment]), [
            'amount' => 350, 'paid_on' => '2026-10-07', 'payment_method' => 'Cash',
        ])->assertRedirect();
        $this->assertEquals(400.0, $expense->fresh()->totalAmount());

        $this->actingAs($this->user)->put(route('credits.payments.update', [$credit, $payment]), [
            'amount' => 300, 'paid_on' => '2026-10-08', 'payment_method' => 'Card', 'sync_linked' => ['amount', 'date'],
        ])->assertRedirect();

        $expense->refresh();
        $this->assertEquals(300.0, $expense->totalAmount());
        $this->assertSame('2026-10-08', $expense->date->toDateString());
        $this->assertSame('UPI', $expense->payment_method);
        $this->assertEquals(300.0, (float) $credit->fresh()->amount_paid);
    }

    public function test_editing_the_expense_updates_its_payment_when_ticked(): void
    {
        [$credit, $payment, $expense] = $this->creditWithFiledPayment();

        $this->actingAs($this->user)->put(route('credits.payments.update', [$credit, $payment]), [
            'amount' => 400, 'paid_on' => '2026-10-05', 'payment_method' => 'UPI',
        ]);

        app(CreditDebtLinkService::class)->syncCreditFromRecord(
            tap($expense)->update(['amount' => 250, 'payment_method' => 'Cash']),
            ['amount' => 400, 'payment_method' => 'UPI', 'date' => '2026-10-05'],
            ['amount', 'payment_method'],
        );

        $payment->refresh();
        $this->assertEquals(250.0, (float) $payment->amount);
        $this->assertSame('Cash', $payment->payment_method);
        $this->assertEquals(250.0, (float) $credit->fresh()->amount_paid);
    }
}
