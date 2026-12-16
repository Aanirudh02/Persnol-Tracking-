<?php

namespace App\Http\Controllers;

use App\Models\Friend;
use App\Models\PersonalExpenseCategory;
use App\Models\Settlement;
use App\Services\FinanceLinkService;
use App\Services\FriendBalanceService;
use App\Services\FriendSettlementService;
use App\Services\LedgerService;
use App\Services\OptionsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FriendController extends Controller
{
    /** How a person's total can read in the list. */
    private const PERSON_STATUSES = [
        'owes_me' => 'Owes me',
        'i_owe' => 'I owe',
        'equal' => 'Equal, still open',
        'settled' => 'Settled',
    ];

    public function index(Request $request, FriendBalanceService $balanceService, LedgerService $ledger, OptionsService $options): View
    {
        $friends = Friend::query()
            ->where('user_id', $request->user()->id)
            ->with(['friendSplits.payments', 'creditDebts', 'settlements'])
            ->orderBy('name')
            ->get();

        $people = $friends->map(function (Friend $friend) use ($balanceService, $ledger): array {
            $net = $balanceService->forFriend($friend)['net'];
            $openCount = $friend->friendSplits->toBase()->merge($friend->creditDebts->toBase())
                ->filter(fn ($entry): bool => in_array($ledger->row($entry)['status'], ['open', 'part', 'extra'], true))
                ->count();

            return [
                'friend' => $friend,
                'net' => $net,
                'entries' => $friend->friendSplits->count() + $friend->creditDebts->count(),
                'open' => $openCount,
                'status' => match (true) {
                    $net > 0 => 'owes_me',
                    $net < 0 => 'i_owe',
                    $openCount > 0 => 'equal',
                    default => 'settled',
                },
            ];
        });

        // One-time people count in the totals, but are listed only under their own filter
        $totalOwedToMe = (float) $people->where('net', '>', 0)->sum('net');
        $totalIOwe = abs((float) $people->where('net', '<', 0)->sum('net'));
        [$oneTime, $saved] = $people->partition(fn (array $person): bool => $person['friend']->is_one_time);

        $search = mb_strtolower(trim((string) $request->query('q', '')));
        $byName = fn ($people) => $people->when($search !== '', fn ($people) => $people->filter(
            fn (array $person): bool => str_contains(mb_strtolower($person['friend']->name), $search)
        ));
        $matching = $byName($saved);
        $matchingOneTime = $byName($oneTime);
        $statusCounts = [
            '' => $matching->count(),
            ...collect(self::PERSON_STATUSES)->map(fn (string $label, string $key): int => $matching->where('status', $key)->count())->all(),
            'one_time' => $matchingOneTime->count(),
        ];
        $status = (string) $request->query('status', '');
        $listed = match (true) {
            $status === 'one_time' => $matchingOneTime->sortBy(fn (array $person): int => $person['open'] > 0 ? 0 : 1)->values(),
            array_key_exists($status, self::PERSON_STATUSES) => $matching->where('status', $status)->values(),
            default => $matching->values(),
        };

        return view('finance.friends.index', [
            'people' => $listed,
            'friends' => $friends->where('is_one_time', false)->values(),
            'hasFriends' => $friends->isNotEmpty(),
            'statuses' => [...self::PERSON_STATUSES, 'one_time' => 'One-time'],
            'oneTimeOwedToMe' => (float) $oneTime->where('net', '>', 0)->sum('net'),
            'oneTimeIOwe' => abs((float) $oneTime->where('net', '<', 0)->sum('net')),
            'statusCounts' => $statusCounts,
            'totalOwedToMe' => $totalOwedToMe,
            'totalIOwe' => $totalIOwe,
            'paymentMethods' => $options->names('payment_method'),
        ]);
    }

    /**
     * One person: every split, credit and debt, each opened in place with its payments.
     */
    public function show(Request $request, Friend $friend, FriendBalanceService $balanceService, LedgerService $ledger, OptionsService $options): View
    {
        $this->authorizeFriend($request, $friend);

        $friend->load('settlements');
        $all = $ledger->forFriend($friend);
        $status = (string) $request->query('status', '');

        return view('finance.friends.show', [
            'friend' => $friend,
            'net' => $balanceService->forFriend($friend)['net'],
            'rows' => $ledger->filter($all, $status, (string) $request->query('q', '')),
            'openRows' => $all->filter(fn (array $row): bool => $row['left'] > 0)->values(),
            'statusCounts' => $ledger->statusCounts($all),
            'settlements' => $friend->settlements->sortByDesc('date')->values(),
            'friends' => Friend::query()->listedFor($request->user()->id, [$friend->id])->get(),
            'paymentMethods' => $options->names('payment_method'),
            'personalCategories' => PersonalExpenseCategory::query()->selectableFor($request->user()->id)->get(),
        ]);
    }

    public function storeFriend(Request $request): RedirectResponse
    {
        $friend = Friend::create([...$this->validateFriend($request), 'user_id' => $request->user()->id]);

        return redirect()->route('friends.index')->with('success', ($friend->isFriend() ? 'Friend' : 'User').' added successfully!');
    }

    public function edit(Request $request, Friend $friend): View
    {
        $this->authorizeFriend($request, $friend);

        return view('finance.friends.edit', compact('friend'));
    }

    public function update(Request $request, Friend $friend): RedirectResponse
    {
        $this->authorizeFriend($request, $friend);
        $friend->update($this->validateFriend($request));

        return redirect()->route('friends.show', $friend)->with('success', $friend->name.' updated.');
    }

    /**
     * A one-time person becomes a saved friend; their splits and balance stay as they are.
     */
    public function saveAsFriend(Request $request, Friend $friend): RedirectResponse
    {
        $this->authorizeFriend($request, $friend);
        $friend->update(['is_one_time' => false]);

        return back()->with('success', $friend->name.' is now in your friends list.');
    }

    /**
     * A person with any record is never deleted: their splits and payments would go with them.
     */
    public function destroy(Request $request, Friend $friend): RedirectResponse
    {
        $this->authorizeFriend($request, $friend);

        if ($friend->hasRecords()) {
            return back()->with('error', $friend->name.' has records, so it cannot be deleted. Delete their splits, credits, debts and settlements first.');
        }

        $friend->delete();

        return redirect()->route('friends.index')->with('success', $friend->name.' deleted.');
    }

    private function authorizeFriend(Request $request, Friend $friend): void
    {
        abort_if($friend->user_id !== $request->user()->id, 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFriend(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'user_type' => ['required', Rule::in(['Friend', 'Not a Friend'])],
            'date_of_birth' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        return [
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'role' => $validated['user_type'],
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];
    }

    public function storeTransaction(Request $request, FinanceLinkService $linkService): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'friend_id' => ['required', 'integer', Rule::exists('friends', 'id')],
            'type' => ['required', Rule::in(['paid_for_friend', 'friend_paid_for_me', 'shared_expense'])],
            'total_amount' => ['required', 'numeric', 'min:0.01'],
            'my_share' => ['required', 'numeric', 'min:0'],
            'friend_share' => ['required', 'numeric', 'min:0'],
            'description' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:50'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $friendExists = Friend::query()
                ->where('user_id', $request->user()->id)
                ->whereKey((int) $request->input('friend_id'))
                ->exists();

            if (! $friendExists) {
                $validator->errors()->add('friend_id', 'Choose one of your own friends.');
            }

            $total = round((float) $request->input('total_amount'), 2);
            $myShare = round((float) $request->input('my_share'), 2);
            $friendShare = round((float) $request->input('friend_share'), 2);

            if (abs(($myShare + $friendShare) - $total) > 0.01) {
                $validator->errors()->add('my_share', 'Shares must add up to the total amount.');
            }
        });

        $validated = $validator->validate();
        $friend = Friend::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($validated['friend_id']);

        $paidByMeAmount = match ($validated['type']) {
            'friend_paid_for_me' => 0,
            default => (float) $validated['total_amount'],
        };

        $linkService->createStandaloneSplit($friend, [
            'description' => $validated['description'],
            'date' => $validated['date'],
            'payment_method' => $validated['payment_method'] ?? null,
            'total_amount' => $validated['total_amount'],
            'my_share' => $validated['my_share'],
            'friend_share' => $validated['friend_share'],
            'paid_by_me_amount' => $paidByMeAmount,
            'paid_by_friend_amount' => round((float) $validated['total_amount'] - $paidByMeAmount, 2),
        ]);

        return redirect()->route('friends.index')->with('success', 'Friend transaction recorded successfully!');
    }

    /**
     * Pay several open entries of one person at once, each with its own amount.
     */
    public function settle(Request $request, Friend $friend, FriendSettlementService $settlementService): RedirectResponse
    {
        $this->authorizeFriend($request, $friend);

        $validated = $request->validate([
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0'],
            'paid_on' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file_payments' => ['nullable', 'boolean'],
            'in_register' => ['nullable', 'boolean'],
        ]);

        $amounts = array_filter(array_map(floatval(...), $validated['amounts']), fn (float $amount): bool => $amount > 0);
        if ($amounts === []) {
            return back()->withInput()->withErrors(['amounts' => 'Enter an amount for at least one entry.']);
        }

        $count = $settlementService->payEntries($friend, $amounts, [
            'paid_on' => $validated['paid_on'],
            'payment_method' => $validated['payment_method'],
            'notes' => $validated['notes'] ?? null,
        ], $request->boolean('file_payments'), $request->boolean('in_register'));

        return redirect()->route('friends.show', $friend)->with('success', $count.' '.str('payment')->plural($count).' recorded for '.$friend->name.'.');
    }

    /**
     * Turn an earlier settlement (saved per person) into a payment of one entry. The balance stays the same.
     */
    public function assignSettlement(Request $request, Friend $friend, Settlement $settlement, FriendSettlementService $settlementService): RedirectResponse
    {
        $this->authorizeFriend($request, $friend);
        abort_if($settlement->friend_id !== $friend->id, 403);

        $validated = $request->validate(['entry' => ['required', 'string', 'max:40']]);
        $settlementService->assignToEntry($friend, $settlement, $validated['entry']);

        return redirect()->route('friends.show', $friend)->with('success', 'Settlement is now a payment of that entry.');
    }
}
