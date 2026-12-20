<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\FamilyCorrection;
use App\Models\FamilyMember;
use App\Models\FamilyMove;
use App\Services\FamilyMemberNameService;
use App\Services\FamilyMoneyService;
use App\Services\FamilyMoveService;
use App\Services\OptionsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Family money: the money each member has in hand, and the cash that goes from one to another.
 */
class FamilyMoneyController extends Controller
{
    public const TABS = ['balance' => 'Balance', 'moves' => 'Money moves', 'who' => 'Who gave whom'];

    public function __construct(private FamilyMoneyService $money, private FamilyMoveService $moves) {}

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'balance';

        return view('finance.family.index', [
            'tab' => $tab,
            ...$this->formData($userId),
            'balances' => $tab === 'balance' ? $this->money->balances($userId) : collect(),
            'unknown' => $tab === 'balance' ? $this->money->unknownNames($userId) : collect(),
            'moves' => $tab === 'moves'
                ? FamilyMove::query()->where('user_id', $userId)->with(['fromMember', 'toMember', 'returnsMove.fromMember', 'returnsMove.toMember', 'givenBack', 'income', 'expense'])->latest('date')->latest('id')->paginate(30)->withQueryString()
                : null,
            'who' => $tab === 'who' ? $this->money->whoGaveWhom($userId) : null,
        ]);
    }

    public function show(Request $request, FamilyMember $familyMember): View
    {
        abort_if($familyMember->user_id !== $request->user()->id, 403);
        $balance = $this->money->balances($familyMember->user_id)->firstWhere(fn (array $row): bool => $row['member']->is($familyMember));

        return view('finance.family.show', [...$this->formData($familyMember->user_id), 'member' => $familyMember, 'balance' => $balance, 'history' => $this->money->history($familyMember)]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$values, $isLinked, $categoryId] = $this->validated($request);
        $move = $this->moves->save($request->user()->id, $values, $isLinked, $categoryId);

        return back()->with('success', $this->sentence($move).' is saved.');
    }

    public function update(Request $request, FamilyMove $move): RedirectResponse
    {
        abort_if($move->user_id !== $request->user()->id, 403);
        [$values, $isLinked, $categoryId] = $this->validated($request, $move);
        $this->moves->save($move->user_id, $values, $isLinked, $categoryId, $move);

        return back()->with('success', $this->sentence($move).' is saved.');
    }

    public function destroy(Request $request, FamilyMove $move): RedirectResponse
    {
        abort_if($move->user_id !== $request->user()->id, 403);
        $sentence = $this->sentence($move);
        $this->moves->delete($move);

        return back()->with('success', $sentence.' is deleted.');
    }

    /**
     * What the member started with, and what happens with money between them and the user.
     */
    public function settings(Request $request, FamilyMember $familyMember): RedirectResponse
    {
        abort_if($familyMember->user_id !== $request->user()->id, 403);
        $validated = $request->validate([
            'opening_balance' => ['nullable', 'numeric', 'min:-9999999999', 'max:9999999999'],
            'opening_as_of' => ['nullable', 'required_with:opening_balance', 'date'],
        ], ['opening_as_of.required_with' => 'Pick the day.']);
        $familyMember->update([
            'opening_balance' => $validated['opening_balance'] ?? null,
            'opening_as_of' => filled($validated['opening_balance'] ?? null) ? $validated['opening_as_of'] : null,
            'add_to_income' => $request->boolean('add_to_income'),
            'add_to_expense' => $request->boolean('add_to_expense'),
        ]);

        return back()->with('success', $familyMember->name.' is saved.');
    }

    /**
     * What the member has in hand on a day. If it is not what was worked out, the difference is written as a correction.
     */
    public function inHand(Request $request, FamilyMember $familyMember): RedirectResponse
    {
        abort_if($familyMember->user_id !== $request->user()->id, 403);
        $start = $familyMember->opening_as_of;
        $validated = $request->validate([
            'in_hand' => ['required', 'numeric', 'min:-9999999999', 'max:9999999999'],
            'counted_on' => ['required', 'date', 'before_or_equal:today', ...($start ? ['after_or_equal:'.$start->toDateString()] : [])],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'in_hand.required' => 'Enter the amount.', 'counted_on.required' => 'Pick the day.', 'counted_on.before_or_equal' => 'Pick today or an earlier day.',
            'counted_on.after_or_equal' => $familyMember->name.' starts on '.$start?->format('d M Y').'. Pick that day or a later one.',
        ]);
        $difference = $this->money->setInHand($familyMember, (float) $validated['in_hand'], Carbon::parse($validated['counted_on']), $validated['notes'] ?? null);
        $hasNow = $familyMember->name.' has ₹'.number_format((float) $validated['in_hand'], 2);

        return back()->with('success', match ($difference) {
            null => $familyMember->name.' is saved.',
            0.0 => $hasNow.', as worked out. Nothing to correct.',
            default => $hasNow.'. Corrected by '.($difference < 0 ? '−' : '+').'₹'.number_format(abs($difference), 2).'.',
        });
    }

    public function destroyCorrection(Request $request, FamilyCorrection $correction): RedirectResponse
    {
        abort_if($correction->user_id !== $request->user()->id, 403);
        $correction->delete();

        return back()->with('success', 'The correction is removed.');
    }

    /**
     * A name in Personal expenses that is no member: make it one, or give its entries to a member.
     */
    public function name(Request $request, FamilyMemberNameService $names): RedirectResponse
    {
        $userId = $request->user()->id;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'member' => ['required', Rule::when($request->input('member') !== 'new', [Rule::exists('family_members', 'id')->where('user_id', $userId)->whereNull('deleted_at')])],
        ], ['member.required' => 'Pick who this is.']);
        if ($validated['member'] === 'new') {
            $names->add($userId, $validated['name']);

            return back()->with('success', $validated['name'].' is a family member now.');
        }
        $member = FamilyMember::query()->findOrFail($validated['member']);
        $count = $names->rename($userId, $validated['name'], $member->name);

        return back()->with('success', $count.' '.($count === 1 ? 'entry' : 'entries').' of '.$validated['name'].' now under '.$member->name.'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(int $userId): array
    {
        $methods = app(OptionsService::class)->names('payment_method');

        return [
            'members' => $this->money->members($userId),
            'categories' => ExpenseCategory::query()->selectableFor($userId)->get(),
            'paymentMethods' => collect($methods)->reject(fn (string $name): bool => strcasecmp($name, 'Split') === 0)->values(),
        ];
    }

    private function sentence(FamilyMove $move): string
    {
        return $move->giver().' → '.$move->taker().', ₹'.number_format((float) $move->amount, 2);
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool, 2: ?int}
     */
    private function validated(Request $request, ?FamilyMove $move = null): array
    {
        $userId = $request->user()->id;
        $memberIds = $this->money->members($userId)->pluck('id')->push($move?->from_member_id, $move?->to_member_id)->filter();
        $returns = $move?->returnsMove ?? FamilyMove::query()->where('user_id', $userId)->with('givenBack')->find($request->integer('returns_move_id'));

        $validated = $request->validate([
            'from' => [Rule::requiredIf($returns === null), 'nullable', Rule::in(['me', 'outside', ...$memberIds->map(fn (int $id): string => (string) $id)])],
            'to' => [Rule::requiredIf($returns === null), 'nullable', Rule::in(['me', ...$memberIds->map(fn (int $id): string => (string) $id)])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:50', 'not_in:Split'],
            'category_id' => ['nullable', Rule::in(ExpenseCategory::query()->selectableFor($userId)->pluck('id'))],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['from.required' => 'Pick who gave it.', 'to.required' => 'Pick who took it.', 'amount.required' => 'Enter the amount.']);

        if ($returns !== null) {
            // Given back: the other way round, and never more than what is left
            $left = $returns->notGivenBack() + (float) ($move?->amount ?? 0);
            if ((float) $validated['amount'] > $left + 0.004) {
                throw ValidationException::withMessages(['amount' => 'Only ₹'.number_format($left, 2).' is not given back yet.']);
            }
            [$from, $to] = [$returns->to_member_id, $returns->from_member_id];
            $isOutside = false;
        } else {
            $isOutside = $validated['from'] === 'outside';
            $from = is_numeric($validated['from']) ? (int) $validated['from'] : null;
            $to = is_numeric($validated['to']) ? (int) $validated['to'] : null;
            if ($isOutside && $to === null) {
                throw ValidationException::withMessages(['to' => 'Money that comes to you from outside is an income. Add it in Income.']);
            }
            if (! $isOutside && $from === $to) {
                throw ValidationException::withMessages(['to' => 'Pick two different people.']);
            }
            $back = (float) $move?->givenBack()->sum('amount');
            if ($move !== null && $back > 0 && ((float) $validated['amount'] < $back || $from !== $move->from_member_id || $to !== $move->to_member_id || $isOutside !== $move->is_from_outside)) {
                throw ValidationException::withMessages(['amount' => '₹'.number_format($back, 2).' is already given back, so the people stay and the amount cannot be lower than that.']);
            }
        }

        $isFromMe = ! $isOutside && $from === null;
        $isLinked = $request->boolean('is_linked') && ($isFromMe || $to === null);
        if ($isLinked && $isFromMe && blank($validated['category_id'] ?? null)) {
            throw ValidationException::withMessages(['category_id' => 'Pick a category.']);
        }

        return [
            [
                'from_member_id' => $from, 'to_member_id' => $to, 'is_from_outside' => $isOutside, 'returns_move_id' => $returns?->id, 'notes' => $validated['notes'] ?? null,
                ...collect($validated)->only(['amount', 'date', 'payment_method'])->all(),
            ],
            $isLinked,
            isset($validated['category_id']) ? (int) $validated['category_id'] : null,
        ];
    }
}
