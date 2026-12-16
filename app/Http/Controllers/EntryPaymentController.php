<?php

namespace App\Http\Controllers;

use App\Models\EntryPayment;
use App\Models\FriendSplit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Payments of a friend split (credits and debts have their own in CreditDebtController).
 */
class EntryPaymentController extends Controller
{
    public function store(Request $request, FriendSplit $friendSplit): RedirectResponse
    {
        abort_if($friendSplit->user_id !== $request->user()->id, 403);

        $validated = $this->validatePayment($request);
        $sign = $friendSplit->owedSign();
        if ($sign === 0) {
            return back()->withInput()->withErrors(['amount' => 'Nobody owes anything for this split.']);
        }

        $isReturn = $request->boolean('is_return');
        if ($isReturn && (float) $validated['amount'] - $friendSplit->extraPaid() > 0.001) {
            return back()->withInput()->withErrors(['amount' => 'Only ₹'.number_format($friendSplit->extraPaid(), 2).' was paid extra.']);
        }

        $friendSplit->payments()->create([
            ...$validated,
            'user_id' => $friendSplit->user_id,
            'direction' => $sign > 0 ? EntryPayment::FRIEND_PAID : EntryPayment::I_PAID,
            'amount' => $isReturn ? -(float) $validated['amount'] : $validated['amount'],
            'notes' => ($validated['notes'] ?? null) ?: ($isReturn ? 'Extra paid, returned' : null),
        ]);

        $friendSplit = $friendSplit->fresh('payments');
        $extra = $friendSplit->extraPaid();

        return back()->with('success', 'Payment recorded. '.($extra > 0
            ? 'Extra paid ₹'.number_format($extra, 2)
            : 'Remaining ₹'.number_format($friendSplit->remaining(), 2)));
    }

    public function update(Request $request, FriendSplit $friendSplit, EntryPayment $payment): RedirectResponse
    {
        $this->authorizePayment($request, $friendSplit, $payment);

        $validated = $this->validatePayment($request);
        if ((float) $payment->amount < 0) {
            $validated['amount'] = -(float) $validated['amount'];
        }
        $payment->update($validated);

        return back()->with('success', 'Payment updated.');
    }

    public function destroy(Request $request, FriendSplit $friendSplit, EntryPayment $payment): RedirectResponse
    {
        $this->authorizePayment($request, $friendSplit, $payment);
        $payment->delete();

        return back()->with('success', 'Payment deleted.'.($payment->in_register ? ' Its cash register line is gone too.' : ''));
    }

    private function authorizePayment(Request $request, FriendSplit $friendSplit, EntryPayment $payment): void
    {
        abort_if($friendSplit->user_id !== $request->user()->id || $payment->friend_split_id !== $friendSplit->id, 403);
    }

    /**
     * @return array{amount: string, paid_on: string, payment_method: ?string, notes?: ?string, in_register: bool}
     */
    private function validatePayment(Request $request): array
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_on' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return [...$validated, 'in_register' => $request->boolean('in_register')];
    }
}
