<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseGroup;
use App\Models\FoodEntry;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\FuelEntry;
use App\Models\Vehicle;
use App\Services\AttachmentService;
use App\Services\AuditService;
use App\Services\CategoryTabsService;
use App\Services\CloudinaryService;
use App\Services\CreditDebtLinkService;
use App\Services\CreditDebtUnlinkService;
use App\Services\ExpenseFormInput;
use App\Services\FinanceLinkService;
use App\Services\FinanceService;
use App\Services\FriendBalanceService;
use App\Services\MoneyBackService;
use App\Services\OneTimePersonService;
use App\Services\OptionsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request, OptionsService $options, CategoryTabsService $categoryTabs, FriendBalanceService $balanceService): View
    {
        $user = $request->user();
        $query = Expense::query()
            ->where('user_id', $user->id)
            ->with([
                'category.parent',
                'attachments',
                'parent',
                'subItems',
                'paidByFriend',
                'expenseGroup.expenses.category.parent',
                'expenseGroup.expenses.attachments',
                'expenseGroup.expenses.parent',
                'expenseGroup.expenses.friendSplits.friend',
                'expenseGroup.expenses.friendSplit.friend',
                'friendSplit.friend',
                'friendSplits.friend',
                'moneyBacks',
                'expenseGroup.expenses.moneyBacks',
            ]);

        $status = $request->get('status', 'active');
        $activeCount = Expense::where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->whereNull('parent_id')
            ->count();
        $archivedCount = Expense::withTrashed()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('is_archived', true)->orWhereNotNull('deleted_at'))
            ->whereNull('parent_id')
            ->count();

        if ($status === 'archived') {
            $query->withTrashed()->where(fn ($q) => $q->where('is_archived', true)->orWhereNotNull('deleted_at'));
        } else {
            $query->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
        }

        $period = $request->get('period', 'all');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');
        $customMonth = $request->get('month');
        if ($customMonth && ($period === 'all' || $period === 'month')) {
            $period = 'month';
        }
        [$startDate, $endDate] = $this->resolveDates($period, $fromDate, $toDate, $customMonth);

        if ($startDate && $endDate) {
            $query->whereBetween('date', [$startDate, $endDate]);
        } elseif ($request->filled('from_date')) {
            $query->where('date', '>=', $request->string('from_date'));
        } elseif ($request->filled('to_date')) {
            $query->where('date', '<=', $request->string('to_date'));
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->string('payment_method'));
        }
        if ($request->boolean('voluntary_only')) {
            $query->where('is_voluntary', true);
        }
        $query->describedAs($request->query('search'));
        $this->applyClosureFilters($query, $request);

        // Counted before the category is applied, so every category keeps its tab
        $countsByCategory = (clone $query)->toBase()->selectRaw('category_id, COUNT(*) as entries')->groupBy('category_id')->pluck('entries', 'category_id')->all();
        $query->inCategory($request->query('category_id'));

        $expenses = $query->orderByDesc('date')->orderByDesc('created_at')->paginate(15)->withQueryString();
        $categories = ExpenseCategory::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where(fn ($query) => $query->whereNull('is_archived')->orWhere('is_archived', false))
            ->orderBy('name')
            ->get();
        $paymentMethods = $options->names('payment_method');

        // Base query for top-level expenses matching current filters
        $baseQuery = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id');

        if ($status === 'archived') {
            $baseQuery->where('is_archived', true);
        } else {
            $baseQuery->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
        }

        if ($startDate && $endDate) {
            $baseQuery->whereBetween('date', [$startDate, $endDate]);
        } elseif ($request->filled('from_date')) {
            $baseQuery->where('date', '>=', $request->string('from_date'));
        } elseif ($request->filled('to_date')) {
            $baseQuery->where('date', '<=', $request->string('to_date'));
        }

        if ($request->filled('payment_method')) {
            $baseQuery->where('payment_method', $request->string('payment_method'));
        }
        $baseQuery->where('is_voluntary', $request->boolean('voluntary_only'));
        $baseQuery->describedAs($request->query('search'));
        $this->applyClosureFilters($baseQuery, $request);

        // Closed expenses are left out of the totals unless asked for (or "Closed only" is chosen)
        $includeClosedInTotal = $request->boolean('include_closed') || $request->get('closure') === 'closed';
        $amountsByCategory = (clone $baseQuery)
            ->when(! $includeClosedInTotal, fn ($query) => $query->where('is_closed', false))
            ->with(['friendSplits', 'friendSplit', 'paidByFriend', 'moneyBacks'])
            ->get()
            ->groupBy('category_id')
            ->map(fn ($items): float => (float) $items->sum(fn (Expense $item): float => $item->myShareAmount()))
            ->all();
        $tabs = $categoryTabs->build(ExpenseCategory::class, $countsByCategory, $amountsByCategory, $request->query('category_id'));
        $baseQuery->inCategory($request->query('category_id'));

        $closedInScope = (clone $baseQuery)->where('is_closed', true)->with(['friendSplits', 'friendSplit', 'paidByFriend', 'moneyBacks'])->get();
        $closedInScopeCount = $closedInScope->count();
        $closedInScopeAmount = round((float) $closedInScope->sum(fn (Expense $item) => $item->myShareAmount()), 2);
        if (! $includeClosedInTotal) {
            $baseQuery->where('is_closed', false);
        }

        $unloggedCount = Expense::where('user_id', $user->id)->whereNull('parent_id')->where('is_unlogged', true)->count();
        $closedCount = Expense::where('user_id', $user->id)->whereNull('parent_id')->where('is_closed', true)->count();
        $unloggedTotal = (float) Expense::where('user_id', $user->id)->whereNull('parent_id')->where('is_unlogged', true)->where('is_voluntary', false)->sum(DB::raw('amount + gst_amount'));

        // 1. Total expenses
        $totalAmount = (float) (clone $baseQuery)->sum(DB::raw('amount + gst_amount'));
        $totalCount = (clone $baseQuery)->count();

        // 2. Expense by payment method breakdown (self vs non-owned)
        $matchingExpenses = (clone $baseQuery)
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', '')
            ->with(['friendSplits', 'friendSplit', 'paidByFriend', 'moneyBacks'])
            ->get();

        $expensesByPayment = [];
        foreach ($matchingExpenses as $item) {
            $method = $item->payment_method ?: 'Other';
            $itemTotal = $item->totalAmount();
            $itemOwned = $item->myShareAmount();
            $itemFriendPaid = $item->totalPaidByFriends();

            if (! isset($expensesByPayment[$method])) {
                $expensesByPayment[$method] = [
                    'total' => 0.0,
                    'owned' => 0.0,
                    'friend' => 0.0,
                ];
            }

            $expensesByPayment[$method]['total'] += $itemTotal;
            $expensesByPayment[$method]['owned'] += $itemOwned;
            $expensesByPayment[$method]['friend'] += $itemFriendPaid;
        }

        uasort($expensesByPayment, fn ($a, $b) => $b['total'] <=> $a['total']);

        // 3. Non-owned / friend-paid expenses breakdown
        $friendPaidBreakdown = [];
        $matchingExpenseIds = (clone $baseQuery)->pluck('id');

        if ($matchingExpenseIds->isNotEmpty()) {
            $splits = FriendSplit::query()
                ->whereIn('expense_id', $matchingExpenseIds)
                ->with('friend')
                ->get();

            $coveredExpenseIds = [];

            foreach ($splits as $split) {
                $paidAmount = (float) $split->paid_by_friend_amount;
                if ($paidAmount <= 0 && (float) $split->friend_share > 0 && (float) $split->paid_by_me_amount <= 0) {
                    $paidAmount = (float) $split->friend_share;
                }
                if ($paidAmount > 0) {
                    $friendName = $split->friend?->name ?? 'Friend';
                    $friendPaidBreakdown[$friendName] = ($friendPaidBreakdown[$friendName] ?? 0.0) + $paidAmount;
                    $coveredExpenseIds[] = $split->expense_id;
                }
            }

            $directFriendExpenses = (clone $baseQuery)
                ->whereNotIn('id', $coveredExpenseIds)
                ->where(function ($q) {
                    $q->where('paid_by_type', 'friend')
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('paid_by')
                                ->where('paid_by', '!=', 'Me')
                                ->where('paid_by', '!=', '');
                        })
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('paid_by_friend_id')
                                ->where('paid_by_type', '!=', 'me');
                        });
                })
                ->with('paidByFriend')
                ->get();

            foreach ($directFriendExpenses as $exp) {
                $friendName = $exp->paidByFriend?->name ?? (trim($exp->paid_by) ?: 'Friend');
                $amount = (float) $exp->totalAmount();
                $friendPaidBreakdown[$friendName] = ($friendPaidBreakdown[$friendName] ?? 0.0) + $amount;
            }
        }

        arsort($friendPaidBreakdown);
        $totalFriendPaid = array_sum($friendPaidBreakdown);
        // Out-of-pocket = each row's own share (older full-bill split rows minus what friends paid)
        $ownedTotalAmount = round((float) (clone $baseQuery)->with(['friendSplits', 'friendSplit', 'paidByFriend', 'moneyBacks'])->get()->sum(fn (Expense $item) => $item->myShareAmount()), 2);

        // While searching: what each friend in the results owes (or is owed) right now, over all their entries
        $friendsInResults = collect();
        if (filled($request->query('search'))) {
            $friendsInResults = Friend::query()
                ->where('user_id', $user->id)
                ->whereIn('id', FriendSplit::query()->whereIn('expense_id', $matchingExpenseIds)->select('friend_id'))
                ->with(['friendSplits.payments', 'creditDebts', 'settlements'])
                ->orderBy('name')
                ->get()
                ->map(fn (Friend $friend): array => ['friend' => $friend, 'net' => $balanceService->forFriend($friend)['net']]);
        }

        return view('finance.expenses.index', compact(
            'tabs',
            'friendsInResults',
            'expenses',
            'categories',
            'totalAmount',
            'ownedTotalAmount',
            'totalCount',
            'paymentMethods',
            'expensesByPayment',
            'friendPaidBreakdown',
            'totalFriendPaid',
            'status',
            'activeCount',
            'archivedCount',
            'period',
            'fromDate',
            'toDate',
            'customMonth',
            'unloggedCount',
            'closedCount',
            'unloggedTotal',
            'includeClosedInTotal',
            'closedInScopeCount',
            'closedInScopeAmount'
        ));
    }

    /**
     * Narrow an expense query to the "Unlogged" or "Open / Closed" views.
     *
     * @param  Builder<Expense>  $query
     */
    private function applyClosureFilters($query, Request $request): void
    {
        if ($request->boolean('unlogged_only')) {
            $query->where('is_unlogged', true);
        }

        match ($request->get('closure')) {
            'open' => $query->where('is_closed', false),
            'closed' => $query->where('is_closed', true),
            default => null,
        };
    }

    /**
     * Mark an expense as settled and closed.
     */
    public function close(Request $request, Expense $expense): RedirectResponse
    {
        abort_if($expense->user_id !== $request->user()->id, 403);

        $expense->markClosed();

        return back()->with('success', 'Expense marked as settled.');
    }

    public function reopen(Request $request, Expense $expense): RedirectResponse
    {
        abort_if($expense->user_id !== $request->user()->id, 403);

        $expense->reopen();

        return back()->with('success', 'Expense reopened.');
    }

    public function create(OptionsService $options): View
    {
        $categories = ExpenseCategory::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', auth()->id()))
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->orderBy('name')
            ->get();
        // The shared "Snacks" category is created once by migration, not on every visit

        $friends = Friend::query()->listedFor(auth()->id())->get();
        $paymentMethods = $options->names('payment_method');
        if (! in_array('Split', $paymentMethods, true)) {
            $paymentMethods[] = 'Split';
        }
        $parents = Expense::query()->where('user_id', auth()->id())->whereNull('parent_id')->latest()->take(30)->get();
        $fuelVehicles = Vehicle::query()->where('user_id', auth()->id())->active()->orderByDesc('is_default')->orderBy('name')->get();
        $defaultFuelVehicle = Vehicle::defaultFor(auth()->id());

        return view('finance.expenses.create', compact('categories', 'friends', 'paymentMethods', 'parents', 'fuelVehicles', 'defaultFuelVehicle'));
    }

    public function store(Request $request, FinanceLinkService $linkService, AttachmentService $attachments, ExpenseFormInput $formInput, OneTimePersonService $oneTimePeople): RedirectResponse
    {
        $formInput->dropOffRows($request);

        return $oneTimePeople->during($request, fn (): RedirectResponse => $this->storeExpense($request, $linkService, $attachments, $formInput, $oneTimePeople));
    }

    private function storeExpense(Request $request, FinanceLinkService $linkService, AttachmentService $attachments, ExpenseFormInput $formInput, OneTimePersonService $oneTimePeople): RedirectResponse
    {
        $validated = $this->validateExpense($request);
        // The fuel box only belongs to a Petrol/Fuel category (main or sub)
        $logsFuel = $request->boolean('log_fuel')
            && $formInput->isFuelCategory(ExpenseCategory::query()->with('parent')->find($validated['category_id'] ?? null));
        $fuelLog = $logsFuel ? $request->validate([
            'fuel_vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)],
            'fuel_litres' => ['required', 'numeric', 'min:0.1'],
            'fuel_odometer' => ['nullable', 'integer', 'min:0'],
            'fuel_station' => ['nullable', 'string', 'max:150'],
        ]) : null;
        $isGrouped = $request->boolean('add_group_expense') && empty($validated['parent_id']);
        $gstAmount = round((float) ($validated['gst_amount'] ?? 0), 2);
        $groupLines = $this->netPaymentLines(collect($validated['group_expenses'] ?? [])
            ->filter(fn (array $line): bool => filled($line['amount'] ?? null) && filled($line['payment_method'] ?? null))
            ->values());
        $singleChange = $this->singleChange($validated);

        $totalBill = (float) $validated['amount'] + $gstAmount;
        $splitData = $this->buildSplitData($validated, $totalBill);

        // If friend paid a portion, register user's paid amount alone in their expenses
        $paidByMe = $splitData ? (float) ($splitData['paid_by_me_amount'] ?? 0) : null;
        $paidByFriends = $splitData ? (float) ($splitData['paid_by_friend_amount'] ?? 0) : 0;
        $hasExplicitShare = $splitData && (($splitData['my_share'] !== null && (float) $splitData['my_share'] > 0) || ($splitData['friend_share'] !== null && (float) $splitData['friend_share'] > 0));

        $registeredAmount = (float) $validated['amount'];
        $registeredGst = $gstAmount;

        if ($splitData !== null && $paidByFriends > 0) {
            $targetUserSpend = $hasExplicitShare && (float) ($splitData['my_share'] ?? 0) > 0
                ? (float) $splitData['my_share']
                : ($paidByMe !== null ? $paidByMe : (float) $validated['amount']);

            if ($targetUserSpend < $totalBill) {
                $registeredAmount = round($targetUserSpend, 2);
                $registeredGst = 0.0;
                $friendPaidList = [];
                if (! empty($splitData['multi_splits'])) {
                    foreach ($splitData['multi_splits'] as $ms) {
                        $p = (float) ($ms['paid_by_friend_amount'] ?? 0);
                        if ($p > 0) {
                            $friend = Friend::query()->find($ms['friend_id']);
                            $friendPaidList[] = ($friend?->name ?? 'Friend').': ₹'.number_format($p, 2);
                        }
                    }
                }
                if (empty($friendPaidList) && ! empty($splitData['friend_id'])) {
                    $friend = Friend::query()->find($splitData['friend_id']);
                    $friendPaidList[] = ($friend?->name ?? 'Friend').': ₹'.number_format($paidByFriends, 2);
                }
                $friendStr = ! empty($friendPaidList) ? implode(', ', $friendPaidList) : 'Friend: ₹'.number_format($paidByFriends, 2);
                $payerNote = 'Total bill: ₹'.number_format($totalBill, 2).' (You paid: ₹'.number_format($paidByMe ?? $registeredAmount, 2).', '.$friendStr.')';
                $validated['notes'] = trim(($validated['notes'] ?? '')."\n".$payerNote);
            }
        }

        if ($isGrouped) {
            if ($groupLines->count() < 2) {
                throw ValidationException::withMessages(['group_expenses' => 'Add at least two payment lines for a payment breakdown.']);
            }

            $groupTotal = round((float) $groupLines->sum(fn (array $line): float => (float) $line['amount']), 2);

            // Lines that add up to the whole bill (amount + GST) are split back into amount and GST
            if (! $splitData && $gstAmount > 0 && abs($groupTotal - $totalBill) <= 0.05) {
                $groupLines = $this->linesWithoutGst($groupLines, (float) $validated['amount']);
                $groupTotal = (float) $validated['amount'];
            }

            // If friend split is active, payment lines break down what the user paid
            $expectedBreakdown = $splitData ? (float) ($splitData['paid_by_me_amount'] ?? 0) : (float) $validated['amount'];

            if ($splitData && $expectedBreakdown <= 0) {
                // Friend paid entire bill; breakdown of user payment is not needed
            } elseif (abs($groupTotal - $expectedBreakdown) > 0.05) {
                $targetLabel = $splitData ? 'your payment share' : 'the total expense amount';

                throw ValidationException::withMessages(['group_expenses' => "Payment breakdown must add up to {$targetLabel} (₹".number_format($expectedBreakdown, 2).').']);
            }
        }

        $imagePath = null;
        if ($request->hasFile('receipt_image')) {
            $imagePath = app(CloudinaryService::class)->upload($request->file('receipt_image'), 'receipts');
        } elseif ($uploadedFile = $request->file('receipt_image')) {
            if (! $uploadedFile->isValid()) {
                throw ValidationException::withMessages(['receipt_image' => 'Receipt upload failed: '.$uploadedFile->getErrorMessage().' (Server limit: '.ini_get('upload_max_filesize').')']);
            }
        }

        $parentId = $validated['parent_id'] ?? null;
        $categoryId = $validated['category_id'] ?? null;
        if ($parentId) {
            $parent = Expense::query()->where('user_id', $request->user()->id)->findOrFail($parentId);
            $categoryId = $parent->category_id;
            if ((float) $validated['amount'] + $gstAmount > $parent->remainingAmount()) {
                throw ValidationException::withMessages(['amount' => 'This sub-item exceeds the remaining amount of the parent expense.']);
            }
            if ($splitData !== null) {
                throw ValidationException::withMessages(['split_with_friend_id' => 'Friend split tracking is only supported on top-level expenses.']);
            }
        }

        // "+ Add subcategory" in the form: created only now, when the expense is saved
        if (! $parentId && $categoryId && filled($request->input('new_subcategory'))) {
            $categoryId = $formInput->subcategoryFor('expense', (int) $categoryId, (string) $request->input('new_subcategory'), $request->user()->id)->id;
        }

        $category = $categoryId ? ExpenseCategory::query()->find($categoryId) : null;
        $isVoluntary = $request->boolean('is_voluntary') || ($category?->is_voluntary ?? false);
        [$paidByLabel, $paidByType, $paidByFriendId] = $this->displayPayerFields($splitData);

        $expenses = DB::transaction(function () use ($request, $validated, $imagePath, $paidByLabel, $paidByType, $paidByFriendId, $parentId, $categoryId, $isVoluntary, $groupLines, $registeredGst, $isGrouped, $splitData, $registeredAmount, $singleChange) {
            $dailyRecord = DailyRecord::query()
                ->where('user_id', $request->user()->id)
                ->whereDate('record_date', $validated['date'])
                ->first();

            if (! $dailyRecord) {
                $dailyRecord = DailyRecord::create([
                    'user_id' => $request->user()->id,
                    'record_date' => $validated['date'],
                ]);
            }

            // If friend split is active with grouped lines, record as a single top-level expense with payment breakdown in notes
            if ($splitData !== null && $isGrouped) {
                $breakdownText = $this->paymentBreakdownText($groupLines);
                $combinedNotes = trim(($validated['notes'] ?? '')."\n".$breakdownText);
                $combinedMethod = $groupLines->pluck('payment_method')->unique()->implode(' + ');
                $lineChange = $this->changeFromLines($groupLines);

                $expense = Expense::create([
                    'user_id' => $request->user()->id,
                    'daily_record_id' => $dailyRecord->id,
                    'category_id' => $categoryId,
                    'parent_id' => $parentId,
                    'expense_group_id' => null,
                    'amount' => $registeredAmount,
                    'gst_amount' => $registeredGst,
                    'date' => $validated['date'],
                    'time' => ! empty($validated['time']) ? substr($validated['time'], 0, 5) : Carbon::now()->format('H:i'),
                    'description' => $validated['description'],
                    'payment_method' => $combinedMethod ?: $validated['payment_method'],
                    ...$lineChange,
                    'paid_by' => $paidByLabel,
                    'paid_by_type' => $paidByType,
                    'paid_by_friend_id' => $paidByFriendId,
                    'split_with_friend_id' => $splitData['friend_id'] ?? null,
                    'split_my_share' => $splitData['my_share'] ?? null,
                    'split_friend_share' => $splitData['friend_share'] ?? null,
                    'notes' => $combinedNotes,
                    'receipt_image' => $imagePath,
                    'is_voluntary' => $isVoluntary,
                    'is_unlogged' => $request->boolean('is_unlogged'),
                    'classification' => $validated['classification'] ?? 'necessary',
                ]);

                AuditService::log('expense', $expense->id, 'created', null, $expense->toArray(), 'Expense created with friend split');

                return collect([$expense]);
            }

            $group = ($isGrouped && $splitData === null)
                ? ExpenseGroup::create([
                    'user_id' => $request->user()->id,
                    'name' => $validated['description'],
                ])
                : null;

            $lines = ($isGrouped && $splitData === null)
                ? $groupLines
                : collect([[
                    'amount' => $registeredAmount,
                    'payment_method' => $validated['payment_method'],
                    ...$singleChange,
                ]]);

            $baseTotal = (float) $lines->sum(fn (array $line): float => (float) $line['amount']);
            $runningGst = 0.0;
            $lineCount = $lines->count();
            $allocatedGst = $lines->values()->map(function (array $line, int $index) use ($registeredGst, $baseTotal, $lineCount, &$runningGst): array {
                if ($index === $lineCount - 1) {
                    $gst = round($registeredGst - $runningGst, 2);
                } else {
                    $gst = $baseTotal > 0 ? round($registeredGst * ((float) $line['amount'] / $baseTotal), 2) : 0.0;
                    $runningGst += $gst;
                }

                $line['gst_amount'] = round($gst, 2);

                return $line;
            });

            return $allocatedGst->map(function (array $line) use ($request, $validated, $imagePath, $paidByLabel, $paidByType, $paidByFriendId, $parentId, $categoryId, $isVoluntary, $dailyRecord, $group, $splitData): Expense {
                $expense = Expense::create([
                    'user_id' => $request->user()->id,
                    'daily_record_id' => $dailyRecord->id,
                    'category_id' => $categoryId,
                    'parent_id' => $parentId,
                    'expense_group_id' => $group?->id,
                    'amount' => $line['amount'],
                    'gst_amount' => $line['gst_amount'] ?? 0,
                    'date' => $validated['date'],
                    'time' => ! empty($validated['time']) ? substr($validated['time'], 0, 5) : Carbon::now()->format('H:i'),
                    'description' => $validated['description'],
                    'payment_method' => $line['payment_method'],
                    'change_received' => $line['change_received'] ?? null,
                    'change_method' => $line['change_method'] ?? null,
                    'paid_by' => $paidByLabel,
                    'paid_by_type' => $paidByType,
                    'paid_by_friend_id' => $paidByFriendId,
                    'split_with_friend_id' => $splitData['friend_id'] ?? null,
                    'split_my_share' => $splitData['my_share'] ?? null,
                    'split_friend_share' => $splitData['friend_share'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'receipt_image' => $imagePath,
                    'is_voluntary' => $isVoluntary,
                    'is_unlogged' => $request->boolean('is_unlogged'),
                    'classification' => $validated['classification'] ?? 'necessary',
                ]);

                AuditService::log('expense', $expense->id, 'created', null, $expense->toArray(), 'Expense created');

                return $expense;
            });
        });

        if ($splitData && $expenses->count() === 1) {
            $linkService->syncExpenseFriendLink($expenses->first(), $splitData);
            $oneTimePeople->recordAlreadyPaid($expenses->first(), (array) $request->input('splits', []));
        }

        if ($expenses->isNotEmpty()) {
            $attachments->syncFromRequest($request, $expenses->first());
        }

        if ($fuelLog && ! $parentId && $expenses->count() === 1) {
            $this->logFuelForExpense($expenses->first(), $fuelLog);
        }

        if ($parentId) {
            return redirect()->route('expenses.show', $parentId)->with('success', 'Sub-item added under parent expense.');
        }

        $message = $expenses->count() > 1 ? 'Grouped expense recorded successfully!' : 'Expense recorded successfully!';

        // "Save & add another": back to an empty form
        return redirect()->route($request->boolean('add_another') ? 'expenses.create' : 'expenses.index')->with('success', $message);
    }

    public function group(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_ids' => 'required|array|min:2',
            'expense_ids.*' => 'integer|exists:expenses,id',
            'name' => 'nullable|string|max:255',
        ]);

        $expenses = Expense::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('expense_group_id')
            ->whereIn('id', $validated['expense_ids'])
            ->get();

        if ($expenses->count() !== count(array_unique($validated['expense_ids']))) {
            return back()->withInput()->with('error', 'Select at least two of your own expenses that are not already in a group. Parent, sub-expense, and friend-split expenses can be grouped.');
        }

        $group = DB::transaction(function () use ($request, $validated, $expenses): ExpenseGroup {
            $group = ExpenseGroup::create([
                'user_id' => $request->user()->id,
                'name' => $validated['name'] ?? $expenses->first()->description,
            ]);
            $expenses->each->update(['expense_group_id' => $group->id]);

            return $group;
        });

        return redirect()->route('expenses.index')->with('success', 'Expenses grouped successfully.');
    }

    public function unassignedExpenses(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->input('q', ''));

        $query = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('expense_group_id')
            ->where(fn ($sub) => $sub->whereNull('is_archived')->orWhere('is_archived', false))
            ->with('category');

        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->where('description', 'like', "%{$q}%")
                    ->orWhere('amount', 'like', "%{$q}%")
                    ->orWhere('payment_method', 'like', "%{$q}%")
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhereHas('parent', fn ($p) => $p->where('name', 'like', "%{$q}%")));
            });
        }

        $expenses = $query->orderByDesc('date')->orderByDesc('id')->take(60)->get();

        return response()->json($expenses->map(fn ($exp) => [
            'id' => $exp->id,
            'description' => $exp->description ?: 'Expense',
            'amount' => number_format($exp->totalAmount(), 2),
            'raw_amount' => $exp->totalAmount(),
            'date' => $exp->date->format('d M Y'),
            'category' => $exp->category?->name ?? 'No category',
            'payment_method' => $exp->payment_method ?: 'Cash',
        ]));
    }

    public function attachExpenses(Request $request, ExpenseGroup $expenseGroup): RedirectResponse
    {
        abort_if($expenseGroup->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'expense_ids' => 'required|array|min:1',
            'expense_ids.*' => 'integer|exists:expenses,id',
        ]);

        $expenses = Expense::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $validated['expense_ids'])
            ->get();

        DB::transaction(function () use ($expenseGroup, $expenses): void {
            $expenses->each->update(['expense_group_id' => $expenseGroup->id]);
        });

        return back()->with('success', count($expenses).' expense(s) added to group "'.$expenseGroup->name.'".');
    }

    public function ungroup(Request $request, ExpenseGroup $expenseGroup): RedirectResponse
    {
        if ($expenseGroup->user_id !== $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($expenseGroup): void {
            $expenseGroup->expenses()->update(['expense_group_id' => null]);
            $expenseGroup->delete();
        });

        return back()->with('success', 'Expense group removed. The expense rows were kept.');
    }

    public function renameGroup(Request $request, ExpenseGroup $expenseGroup): RedirectResponse
    {
        if ($expenseGroup->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $expenseGroup->update(['name' => $validated['name']]);

        return back()->with('success', 'Expense group name updated.');
    }

    public function updateGroupPaymentMethod(Request $request, ExpenseGroup $expenseGroup, Expense $expense): RedirectResponse
    {
        if ($expenseGroup->user_id !== $request->user()->id
            || $expense->user_id !== $request->user()->id
            || $expense->expense_group_id !== $expenseGroup->id) {
            abort(403);
        }

        $validated = $request->validate([
            'payment_method' => 'required|string|max:50',
        ]);

        $expense->update(['payment_method' => $validated['payment_method']]);

        return back()->with('success', 'Payment method updated.');
    }

    public function show(Expense $expense, OptionsService $options): View
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        $expense->load(['moneyBacks', 'category.parent', 'attachments', 'subItems.category', 'foodEntries.category', 'paidByFriend', 'splitWithFriend', 'expenseGroup.expenses', 'friendSplit.friend', 'friendSplits.friend']);
        $unlinkableFoods = FoodEntry::query()
            ->where('user_id', auth()->id())
            ->whereDate('date', $expense->date)
            ->where(function ($query) use ($expense) {
                $query->whereNull('expense_id')->orWhere('expense_id', '!=', $expense->id);
            })
            ->orderByDesc('created_at')
            ->take(30)
            ->get();

        $paymentMethods = $options->names('payment_method');

        $editHistory = AuditLog::query()
            ->where('module', 'expense')
            ->where('record_id', $expense->id)
            ->where('action', 'updated')
            ->latest('id')
            ->get();

        return view('finance.expenses.show', compact('expense', 'unlinkableFoods', 'paymentMethods', 'editHistory'));
    }

    public function linkFood(Request $request, Expense $expense): RedirectResponse
    {
        if ($expense->user_id !== $request->user()->id || $expense->parent_id) {
            abort(403);
        }

        $validated = $request->validate([
            'food_entry_ids' => 'required|array|min:1',
            'food_entry_ids.*' => 'exists:food_entries,id',
        ]);

        DB::transaction(function () use ($request, $validated, $expense): void {
            $foodEntries = FoodEntry::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('id', $validated['food_entry_ids'])
                ->lockForUpdate()
                ->get();

            if ($foodEntries->count() !== count($validated['food_entry_ids'])) {
                abort(422, 'One or more selected food entries are unavailable.');
            }

            if ($foodEntries->contains(fn (FoodEntry $food): bool => $food->expense_id && $food->expense_id !== $expense->id)) {
                abort(422, 'A selected food entry is already linked to another expense.');
            }

            $requestedAmount = (float) $foodEntries->whereNull('expense_id')->sum('amount');
            if ($requestedAmount > $expense->remainingAmount()) {
                abort(422, 'The selected food entries exceed the remaining amount of this expense.');
            }

            $foodEntries->each->update(['expense_id' => $expense->id]);
        });

        return back()->with('success', 'Food/snack items linked under this expense.');
    }

    public function edit(Expense $expense, FinanceService $financeService, OptionsService $options, CreditDebtLinkService $creditLinkService): View|RedirectResponse
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $financeService->canEdit('expense', $expense)) {
            return redirect()->route('expenses.index')->with('error', 'This expense is locked and can no longer be edited.');
        }

        $expense->load(['friendSplits.friend', 'friendSplit.friend']);
        $isCombination = $expense->isCombinationPayment();
        $originalBillTotal = $expense->originalBillTotal();
        $categories = ExpenseCategory::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', auth()->id()))
            ->where(function ($q) use ($expense) {
                $q->whereNull('is_archived')->orWhere('is_archived', false)->orWhere('id', $expense->category_id);
            })
            ->orderBy('name')
            ->get();
        $friends = Friend::query()->listedFor(auth()->id(), [$expense->split_with_friend_id, $expense->paid_by_friend_id, ...$expense->friendSplits->pluck('friend_id')->all()])->get();
        $paymentMethods = $options->names('payment_method');
        if (! in_array('Split', $paymentMethods, true)) {
            $paymentMethods[] = 'Split';
        }

        $creditLinked = $creditLinkService->describeCreditFor($expense);

        return view('finance.expenses.edit', compact('expense', 'categories', 'friends', 'paymentMethods', 'isCombination', 'originalBillTotal', 'creditLinked'));
    }

    public function update(Request $request, Expense $expense, FinanceService $financeService, FinanceLinkService $linkService, CreditDebtLinkService $creditLinkService, AttachmentService $attachments, ExpenseFormInput $formInput, OneTimePersonService $oneTimePeople): RedirectResponse
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $financeService->canEdit('expense', $expense)) {
            return redirect()->route('expenses.index')->with('error', 'This expense is locked and can no longer be edited.');
        }

        $formInput->dropOffRows($request);

        return $oneTimePeople->during($request, fn (): RedirectResponse => $this->updateExpense($request, $expense, $linkService, $creditLinkService, $attachments, $formInput));
    }

    private function updateExpense(Request $request, Expense $expense, FinanceLinkService $linkService, CreditDebtLinkService $creditLinkService, AttachmentService $attachments, ExpenseFormInput $formInput): RedirectResponse
    {
        $validated = $this->validateExpense($request, false);
        if (! empty($validated['category_id']) && filled($request->input('new_subcategory'))) {
            $validated['category_id'] = $formInput->subcategoryFor('expense', (int) $validated['category_id'], (string) $request->input('new_subcategory'), $request->user()->id)->id;
        }
        $oldValues = $expense->only(['amount', 'gst_amount', 'category_id', 'date', 'description', 'payment_method']);
        $valuesBeforeEdit = [
            'payment_method' => $expense->payment_method,
            'date' => $expense->date?->toDateString(),
            'amount' => $expense->totalAmount(),
        ];

        $category = ! empty($validated['category_id']) ? ExpenseCategory::query()->find($validated['category_id']) : null;
        $totalBill = round((float) $validated['amount'] + (float) ($validated['gst_amount'] ?? 0), 2);
        $splitData = $this->buildSplitData($validated, $totalBill);
        [$paidByLabel, $paidByType, $paidByFriendId] = $this->displayPayerFields($splitData);

        // Checked before the receipt upload so a rejected form leaves no orphan file
        $paidByUser = $splitData ? (float) ($splitData['paid_by_me_amount'] ?? 0) : $totalBill;
        $breakdownLines = $this->validatePaymentBreakdown($request, $paidByUser);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = app(CloudinaryService::class)->upload($request->file('receipt_image'), 'receipts');
        } elseif ($uploadedFile = $request->file('receipt_image')) {
            if (! $uploadedFile->isValid()) {
                throw ValidationException::withMessages(['receipt_image' => 'Receipt upload failed: '.$uploadedFile->getErrorMessage().' (Server limit: '.ini_get('upload_max_filesize').')']);
            }
        }

        $paidByMe = $splitData ? (float) ($splitData['paid_by_me_amount'] ?? 0) : null;
        $paidByFriends = $splitData ? (float) ($splitData['paid_by_friend_amount'] ?? 0) : 0;
        $hasExplicitShare = $splitData && (($splitData['my_share'] !== null && (float) $splitData['my_share'] > 0) || ($splitData['friend_share'] !== null && (float) $splitData['friend_share'] > 0));

        $registeredAmount = (float) $validated['amount'];
        $registeredGst = (float) ($validated['gst_amount'] ?? 0);

        $cleanNotes = preg_replace('/(?:\r?\n)?Total bill:\s*₹?[^\r\n]+/i', '', $validated['notes'] ?? '');
        $validated['notes'] = trim((string) $cleanNotes);

        if ($splitData !== null && $paidByFriends > 0) {
            $targetUserSpend = $hasExplicitShare && (float) ($splitData['my_share'] ?? 0) > 0
                ? (float) $splitData['my_share']
                : ($paidByMe !== null ? $paidByMe : (float) $validated['amount']);

            if ($targetUserSpend < $totalBill) {
                $registeredAmount = round($targetUserSpend, 2);
                $registeredGst = 0.0;
                $friendPaidList = [];
                if (! empty($splitData['multi_splits'])) {
                    foreach ($splitData['multi_splits'] as $ms) {
                        $p = (float) ($ms['paid_by_friend_amount'] ?? 0);
                        if ($p > 0) {
                            $friend = Friend::query()->find($ms['friend_id']);
                            $friendPaidList[] = ($friend?->name ?? 'Friend').': ₹'.number_format($p, 2);
                        }
                    }
                }
                if (empty($friendPaidList) && ! empty($splitData['friend_id'])) {
                    $friend = Friend::query()->find($splitData['friend_id']);
                    $friendPaidList[] = ($friend?->name ?? 'Friend').': ₹'.number_format($paidByFriends, 2);
                }
                $friendStr = ! empty($friendPaidList) ? implode(', ', $friendPaidList) : 'Friend: ₹'.number_format($paidByFriends, 2);
                $payerNote = 'Total bill: ₹'.number_format($totalBill, 2).' (You paid: ₹'.number_format($paidByMe ?? $registeredAmount, 2).', '.$friendStr.')';
                $validated['notes'] = trim($validated['notes']."\n".$payerNote);
            }
        }
        // The breakdown lives on this one record, as method "UPI + Cash" plus a notes line
        $validated['notes'] = Expense::withoutPaymentBreakdown($validated['notes']);
        if ($breakdownLines->isNotEmpty()) {
            $validated['payment_method'] = $breakdownLines->pluck('payment_method')->implode(' + ');
            $validated['notes'] = trim($validated['notes']."\n".$this->paymentBreakdownText($breakdownLines));
            $validated = [...$validated, ...$this->changeFromLines($breakdownLines)];
        } else {
            $validated = [...$validated, ...$this->singleChange($validated)];
        }

        $validated['amount'] = $registeredAmount;
        $validated['gst_amount'] = $registeredGst;
        app(MoneyBackService::class)->assertAmountCoversMoneyBack($expense, round($registeredAmount + $registeredGst, 2));
        if (! empty($validated['time'])) {
            $validated['time'] = substr($validated['time'], 0, 5);
        }

        $expense->update([
            ...collect($validated)->except([
                'reason',
                'split_paid_by_type',
                'split_paid_by_me_amount',
                'split_paid_by_friend_amount',
                'splits',
                'record_as_combination',
            ])->all(),
            'paid_by' => $paidByLabel,
            'paid_by_type' => $paidByType,
            'paid_by_friend_id' => $paidByFriendId,
            'split_with_friend_id' => $splitData['friend_id'] ?? null,
            'split_my_share' => $splitData['my_share'] ?? null,
            'split_friend_share' => $splitData['friend_share'] ?? null,
            'is_voluntary' => $request->boolean('is_voluntary') || ($category?->is_voluntary ?? false),
            'is_unlogged' => $request->boolean('is_unlogged'),
        ]);

        if ($splitData) {
            $linkService->syncExpenseFriendLink($expense, $splitData);
        } else {
            $linkService->removeExpenseFriendLink($expense);
        }

        $attachments->syncFromRequest($request, $expense);

        AuditService::log(
            module: 'expense',
            recordId: $expense->id,
            action: 'updated',
            oldValues: $oldValues,
            newValues: $expense->only(['amount', 'gst_amount', 'category_id', 'date', 'description', 'payment_method']),
            reason: $request->input('reason', 'Updated by user')
        );

        // Only when the user confirmed "update both places" in the prompt
        $syncSummary = $creditLinkService->syncCreditFromRecord(
            $expense->fresh(),
            $valuesBeforeEdit,
            $creditLinkService->requestedFields($request->input('sync_linked', []))
        );

        return redirect()->route('expenses.index')->with('success', trim('Expense updated successfully! '.implode(' ', $syncSummary)));
    }

    public function detachFromGroup(Request $request, ExpenseGroup $expenseGroup, Expense $expense): RedirectResponse
    {
        if ($expenseGroup->user_id !== $request->user()->id
            || $expense->user_id !== $request->user()->id
            || $expense->expense_group_id !== $expenseGroup->id) {
            abort(403);
        }

        $expense->update(['expense_group_id' => null]);

        if ($expenseGroup->expenses()->count() <= 1) {
            $expenseGroup->expenses()->update(['expense_group_id' => null]);
            $expenseGroup->delete();

            return back()->with('success', 'Expense detached from group. Group dissolved as fewer than 2 items remain.');
        }

        return back()->with('success', 'Expense detached from group.');
    }

    public function archive(Request $request, Expense $expense): RedirectResponse
    {
        if ($expense->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($expense->trashed()) {
            $expense->restore();
            $this->relinkRestoredExpense($expense);
        }

        $expense->update(['is_archived' => true]);

        return back()->with('success', 'Expense archived to Historical records.');
    }

    public function restore(Request $request, Expense $expense): RedirectResponse
    {
        if ($expense->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($expense->trashed()) {
            $expense->restore();
            $this->relinkRestoredExpense($expense);
        }

        $expense->update(['is_archived' => false]);

        return back()->with('success', 'Expense restored to Active expenses.');
    }

    /**
     * Deleting an expense removed its friend split, so a restored split expense
     * dropped out of friend balances. Rebuild it from the split fields kept on the row.
     */
    private function relinkRestoredExpense(Expense $expense): void
    {
        if ($expense->split_with_friend_id || $expense->paid_by_friend_id) {
            app(FinanceLinkService::class)->syncExpenseFriendLink($expense);
        }
    }

    public function destroy(Request $request, Expense $expense, FinanceLinkService $linkService, FinanceService $financeService, CreditDebtUnlinkService $unlinkService): RedirectResponse
    {
        if ($expense->user_id !== auth()->id()) {
            abort(403);
        }

        if ($request->input('action') === 'archive') {
            return $this->archive($request, $expense);
        }

        // Same rule as editing: locked / out-of-window expenses can't be removed either
        if (! $expense->trashed() && ! $expense->is_archived && ! $financeService->canEdit('expense', $expense)) {
            return back()->with('error', '🔒 This expense is locked and cannot be deleted.');
        }

        if ($expense->subItems()->exists() || $expense->foodEntries()->exists()) {
            return back()->with('error', 'Cannot delete expense with linked sub-items or food entries.');
        }

        $permanent = $request->boolean('permanent') || $request->input('action') === 'delete_permanent' || $expense->is_archived || $expense->trashed();

        $choice = $unlinkService->deleteChoiceFor($expense, $request, route('expenses.destroy', $expense), $request->only(['permanent', 'action']));
        if ($choice) {
            return back()->with('link_choice', $choice);
        }

        $paidSplit = $expense->friendSplits()->whereHas('payments')->with('friend')->first();
        if ($paidSplit) {
            $name = $paidSplit->friend?->name ?? 'a friend';

            return back()->with('error', 'This expense has split payments from '.$name.'. Delete those payments on the '.$name.' page first.');
        }

        DB::transaction(function () use ($request, $expense, $linkService, $permanent, $unlinkService): void {
            $unlinkService->beforeRecordDeleted($expense, $request->input(CreditDebtUnlinkService::FIELD), $permanent);

            // Gracefully disassociate petrol log if linked
            if ($expense->fuelEntry()->exists()) {
                $expense->fuelEntry()->update(['expense_id' => null]);
            }

            $linkService->removeExpenseFriendLink($expense);

            // Income tallies against a deleted expense would keep inflating "tallied" totals
            $expense->incomeTallies()->delete();

            AuditService::log(
                module: 'expense',
                recordId: $expense->id,
                action: 'deleted',
                oldValues: $expense->toArray(),
                reason: 'Deleted by user'
            );

            $permanent ? $expense->forceDelete() : $expense->delete();
        });

        if ($permanent) {
            return back()->with('success', 'Expense permanently deleted.');
        }

        return redirect()->route('expenses.index')->with('success', 'Expense moved to Historical records.');
    }

    /**
     * Payment lines for an edited expense. Empty when the breakdown is off, or when
     * a friend paid the whole bill and there is nothing of the user's to break down.
     *
     * @return Collection<int, array{amount: mixed, payment_method: string}>
     */
    private function validatePaymentBreakdown(Request $request, float $paidByUser): Collection
    {
        if (! $request->boolean('add_group_expense') || $paidByUser <= 0) {
            return collect();
        }

        $validated = $request->validate([
            'group_expenses' => ['required', 'array', 'min:2'],
            'group_expenses.*.amount' => ['required', 'numeric', 'min:0.01'],
            'group_expenses.*.payment_method' => ['required', 'string', 'max:50', 'distinct'],
            'group_expenses.*.change' => ['nullable', 'numeric', 'min:0'],
        ], [
            'group_expenses.required' => 'Add at least two payment lines for a payment breakdown.',
            'group_expenses.min' => 'Add at least two payment lines for a payment breakdown.',
            'group_expenses.*.amount.required' => 'Enter an amount on every payment line.',
            'group_expenses.*.payment_method.distinct' => 'Use each payment method only once in the breakdown.',
        ]);

        $lines = $this->netPaymentLines(collect($validated['group_expenses'])->values());
        $this->changeFromLines($lines);

        if (abs((float) $lines->sum('amount') - $paidByUser) > 0.05) {
            throw ValidationException::withMessages([
                'group_expenses' => 'Payment breakdown must add up to what you paid (₹'.number_format($paidByUser, 2).').',
            ]);
        }

        return $lines;
    }

    /**
     * Payment lines as entered (amount given, change back) turned into what each line really
     * paid. The change stays on the line, as change that came back the same way.
     *
     * @param  Collection<int, array{amount: mixed, payment_method: string, change?: mixed}>  $lines
     * @return Collection<int, array{amount: float, payment_method: string, change_received: ?float, change_method: null}>
     */
    private function netPaymentLines(Collection $lines): Collection
    {
        return $lines->map(function (array $line, int $index): array {
            $given = round((float) $line['amount'], 2);
            $change = round((float) ($line['change'] ?? 0), 2);

            if ($change > 0 && $change >= $given) {
                throw ValidationException::withMessages([
                    "group_expenses.{$index}.change" => 'Change back must be less than the amount given on that line.',
                ]);
            }

            return [
                'amount' => round($given - $change, 2),
                'payment_method' => $line['payment_method'],
                'change_received' => $change > 0 ? $change : null,
                'change_method' => null,
            ];
        })->values();
    }

    /**
     * Payment lines entered against the whole bill (amount + GST), turned into lines of the amount
     * alone: each keeps its share, and the GST is spread over them again when the rows are made.
     *
     * @param  Collection<int, array{amount: float, payment_method: string, change_received: ?float, change_method: null}>  $lines
     * @return Collection<int, array{amount: float, payment_method: string, change_received: ?float, change_method: null}>
     */
    private function linesWithoutGst(Collection $lines, float $amount): Collection
    {
        $billTotal = (float) $lines->sum('amount');
        $allocated = 0.0;
        $last = $lines->count() - 1;

        return $lines->values()->map(function (array $line, int $index) use ($billTotal, $amount, &$allocated, $last): array {
            $share = $index === $last ? round($amount - $allocated, 2) : round($amount * ((float) $line['amount'] / $billTotal), 2);
            $allocated += $share;
            $line['amount'] = $share;

            return $line;
        });
    }

    /**
     * Change kept on one record that has several payment lines: only one line can have it.
     *
     * @param  Collection<int, array{amount: float, payment_method: string, change_received: ?float}>  $lines
     * @return array{change_received: ?float, change_method: ?string}
     */
    private function changeFromLines(Collection $lines): array
    {
        $withChange = $lines->filter(fn (array $line): bool => (float) ($line['change_received'] ?? 0) > 0)->values();

        if ($withChange->count() > 1) {
            throw ValidationException::withMessages([
                'group_expenses' => 'Change back can be on one payment line only.',
            ]);
        }

        $line = $withChange->first();

        return [
            'change_received' => $line ? (float) $line['change_received'] : null,
            'change_method' => $line ? $line['payment_method'] : null,
        ];
    }

    /**
     * Change from the single "Change received" box; the method is kept only when it differs.
     *
     * @param  array<string, mixed>  $validated
     * @return array{change_received: ?float, change_method: ?string}
     */
    private function singleChange(array $validated): array
    {
        $change = round((float) ($validated['change_received'] ?? 0), 2);
        $method = $validated['change_method'] ?? null;

        return [
            'change_received' => $change > 0 ? $change : null,
            'change_method' => $change > 0 && filled($method) && $method !== ($validated['payment_method'] ?? null) ? $method : null,
        ];
    }

    /**
     * @param  Collection<int, array{amount: mixed, payment_method: string}>  $lines
     */
    private function paymentBreakdownText(Collection $lines): string
    {
        return 'Payment breakdown: '.$lines
            ->map(fn (array $line): string => $line['payment_method'].' ₹'.number_format((float) $line['amount'], 2))
            ->implode(', ');
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * "Also log fuel" on a Petrol expense: add the linked petrol entry in the same save.
     *
     * @param  array{fuel_vehicle_id?: int|null, fuel_litres: float|string, fuel_odometer?: int|null, fuel_station?: string|null}  $fuelLog
     */
    private function logFuelForExpense(Expense $expense, array $fuelLog): FuelEntry
    {
        $litres = (float) $fuelLog['fuel_litres'];
        $amount = (float) $expense->amount + (float) $expense->gst_amount;

        $fuel = FuelEntry::create([
            'user_id' => $expense->user_id,
            'vehicle_id' => $fuelLog['fuel_vehicle_id'] ?? Vehicle::defaultFor($expense->user_id)?->id,
            'daily_record_id' => $expense->daily_record_id,
            'expense_id' => $expense->id,
            'date' => $expense->date,
            'time' => $expense->time,
            'amount' => $amount,
            'litres' => $litres,
            'price_per_litre' => round($amount / $litres, 2),
            'odometer' => $fuelLog['fuel_odometer'] ?? null,
            'petrol_station' => $fuelLog['fuel_station'] ?? null,
            'payment_method' => $expense->payment_method,
            'notes' => $expense->notes,
        ]);

        AuditService::log('fuel', $fuel->id, 'created', null, $fuel->toArray(), 'Petrol record created from expense');

        return $fuel;
    }

    private function validateExpense(Request $request, bool $isCreate = true): array
    {
        if ($request->filled('time')) {
            $rawTime = trim((string) $request->input('time'));
            if (preg_match('/^(\d{1,2}:\d{2})(:\d{2})?$/', $rawTime, $m)) {
                $request->merge(['time' => $m[1]]);
            }
        }

        $rawSplits = collect($request->input('splits', []))
            ->filter(fn ($s) => ! empty($s['friend_id']) && (int) $s['friend_id'] > 0)
            ->values();
        $paidByMe = round((float) $request->input('split_paid_by_me_amount', 0), 2);
        $friendsPaidTotal = $rawSplits->isNotEmpty()
            ? round((float) $rawSplits->sum(fn ($s) => (float) ($s['paid_by_friend_amount'] ?? 0)), 2)
            : round((float) $request->input('split_paid_by_friend_amount', 0), 2);

        $currentAmount = round((float) $request->input('amount', 0), 2);
        if ($friendsPaidTotal > 0) {
            $totalPaid = round($paidByMe + $friendsPaidTotal, 2);
            if ($currentAmount <= 0.05 || ($request->boolean('record_as_combination') && abs($totalPaid - $currentAmount) > 0.05 && abs($paidByMe - $currentAmount) <= 0.05)) {
                $request->merge(['amount' => $totalPaid]);
            }
        }

        $rules = [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'gst_amount' => ['nullable', 'numeric', 'min:0'],
            'category_id' => [
                // Every expense has a category; a sub-item takes its parent's
                Rule::requiredIf(fn (): bool => ! $request->filled('parent_id')),
                'nullable',
                'integer',
                Rule::exists('expense_categories', 'id')->where(
                    fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id)
                ),
            ],
            'date' => ['required', 'date'],
            'time' => ['nullable', 'date_format:H:i,H:i:s'],
            'description' => ['required', 'string', 'max:255'],
            'payment_method' => ['required', 'string', 'max:50'],
            'change_received' => ['nullable', 'numeric', 'min:0'],
            'change_method' => ['nullable', 'string', 'max:50'],
            'receipt_image' => ['nullable', 'image', 'max:5120'],
            ...AttachmentService::rules(),
            'notes' => ['nullable', 'string'],
            'classification' => ['nullable', 'string', 'in:necessary,unwanted,emergency'],
            'is_voluntary' => ['nullable', 'boolean'],
            'record_as_combination' => ['nullable', 'boolean'],
            'split_with_friend_id' => ['nullable', 'integer'],
            'split_my_share' => ['nullable', 'numeric', 'min:0'],
            'split_friend_share' => ['nullable', 'numeric', 'min:0'],
            'split_paid_by_type' => ['nullable', 'in:me,friend,split'],
            'split_paid_by_me_amount' => ['nullable', 'numeric', 'min:0'],
            'split_paid_by_friend_amount' => ['nullable', 'numeric', 'min:0'],
            'split_friend_payment_method' => ['nullable', 'string', 'max:50'],
            'splits' => ['nullable', 'array'],
            'splits.*.friend_id' => ['nullable', 'integer', 'distinct'],
            'splits.*.friend_share' => ['nullable', 'numeric', 'min:0'],
            'splits.*.paid_by_friend_amount' => ['nullable', 'numeric', 'min:0'],
            'splits.*.payment_method' => ['nullable', 'string', 'max:50'],
            'splits.*.settled' => ['nullable', 'boolean'],
        ];

        if ($isCreate) {
            if (! $request->boolean('add_group_expense')) {
                $request->request->remove('group_expenses');
                $request->request->remove('add_group_expense');
                $rules['parent_id'] = ['nullable', 'integer', 'exists:expenses,id'];
            } else {
                $filteredGroup = collect($request->input('group_expenses', []))
                    ->filter(fn ($row) => is_array($row) && (filled($row['amount'] ?? null) || filled($row['payment_method'] ?? null)))
                    ->values()
                    ->all();
                $request->merge(['group_expenses' => $filteredGroup]);

                $rules['parent_id'] = ['nullable', 'integer', 'exists:expenses,id'];
                $rules['add_group_expense'] = ['nullable', 'boolean'];
                $rules['group_expenses'] = ['required', 'array', 'min:2'];
                $rules['group_expenses.*.amount'] = ['required', 'numeric', 'min:0.01'];
                $rules['group_expenses.*.payment_method'] = ['required', 'string', 'max:50'];
                $rules['group_expenses.*.change'] = ['nullable', 'numeric', 'min:0'];
            }
        }

        // The compact form's rows that are on must be filled in (the browser checks the same)
        if ($request->boolean('has_change')) {
            $rules['change_received'] = ['required', 'numeric', 'gt:0'];
        }
        if (isset($rules['group_expenses.*.payment_method'])) {
            $rules['group_expenses.*.payment_method'][] = 'distinct';
        }

        $validator = Validator::make($request->all(), $rules, [
            'change_received.required' => 'Enter the change you got back, or turn Change received off.',
            'change_received.gt' => 'Enter the change you got back, or turn Change received off.',
            'category_id.required' => 'Pick a category.',
            'group_expenses.*.payment_method.distinct' => 'Use each payment method only once.',
            'group_expenses.min' => 'Add a second payment line, or turn off Pay with more than one method.',
            'group_expenses.required' => 'Add a second payment line, or turn off Pay with more than one method.',
            'group_expenses.*.amount.required' => 'Enter an amount on every payment line.',
        ]);
        $validator->after(function ($validator) use ($request): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($request->boolean('has_payers')) {
                foreach ((array) $request->input('splits', []) as $index => $split) {
                    if (is_array($split) && blank($split['friend_id'] ?? null)) {
                        $validator->errors()->add("splits.{$index}.friend_id", 'Pick each payer, or turn off Record as combination.');
                    }
                }
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
            }

            $rawSplits = collect($request->input('splits', []))
                ->filter(fn ($s) => ! empty($s['friend_id']) && (int) $s['friend_id'] > 0)
                ->values();

            $singleFriendId = $request->integer('split_with_friend_id');

            if ($rawSplits->isEmpty() && ! $singleFriendId) {
                return;
            }

            $total = round((float) $request->input('amount') + (float) $request->input('gst_amount', 0), 2);

            if ($rawSplits->isNotEmpty()) {
                $friendIds = $rawSplits->pluck('friend_id')->all();
                $userFriendsCount = Friend::query()
                    ->where('user_id', $request->user()->id)
                    ->whereIn('id', $friendIds)
                    ->count();

                if ($userFriendsCount !== count(array_unique($friendIds))) {
                    $validator->errors()->add('splits', 'Choose friends from your own friends list.');

                    return;
                }

                $friendsSharesTotal = round((float) $rawSplits->sum(fn ($s) => (float) ($s['friend_share'] ?? 0)), 2);
                $friendsPaidTotal = round((float) $rawSplits->sum(fn ($s) => (float) ($s['paid_by_friend_amount'] ?? 0)), 2);
                $myShare = round((float) $request->input('split_my_share', 0), 2);
                $paidByMe = round((float) $request->input('split_paid_by_me_amount', 0), 2);

                $paidMatchesTotal = abs(($paidByMe + $friendsPaidTotal) - $total) <= 0.05;
                $hasExplicitShares = ($myShare > 0 || $friendsSharesTotal > 0);
                $isCombinationMode = $request->boolean('record_as_combination')
                    || ($paidMatchesTotal && ! $hasExplicitShares);

                if (! $isCombinationMode && abs(($myShare + $friendsSharesTotal) - $total) > 0.05) {
                    $validator->errors()->add('split_my_share', 'Total shares (your share ₹'.number_format($myShare, 2).' + friends ₹'.number_format($friendsSharesTotal, 2).') must equal total expense ₹'.number_format($total, 2).'.');
                }

                if (abs(($paidByMe + $friendsPaidTotal) - $total) > 0.05) {
                    $validator->errors()->add('split_paid_by_me_amount', 'Total paid amounts (you ₹'.number_format($paidByMe, 2).' + friends ₹'.number_format($friendsPaidTotal, 2).') must equal total expense ₹'.number_format($total, 2).'.');
                }
            } else {
                $friendExists = Friend::query()
                    ->where('user_id', $request->user()->id)
                    ->whereKey($singleFriendId)
                    ->exists();

                if (! $friendExists) {
                    $validator->errors()->add('split_with_friend_id', 'Choose one of your own friends.');

                    return;
                }

                $myShare = round((float) $request->input('split_my_share', 0), 2);
                $friendShare = round((float) $request->input('split_friend_share', 0), 2);

                $mode = $request->input('split_paid_by_type', 'me');
                $paidByMe = match ($mode) {
                    'friend' => 0.0,
                    'split' => round((float) $request->input('split_paid_by_me_amount', 0), 2),
                    default => $total,
                };
                $paidByFriend = $mode === 'me'
                    ? 0.0
                    : ($mode === 'split'
                        ? round((float) $request->input('split_paid_by_friend_amount', 0), 2)
                        : $total);

                $paidMatchesTotal = abs(($paidByMe + $paidByFriend) - $total) <= 0.05;
                $hasExplicitShares = ($myShare > 0 || $friendShare > 0);
                $isCombinationMode = $request->boolean('record_as_combination')
                    || ($paidMatchesTotal && ! $hasExplicitShares);

                if (! $isCombinationMode) {
                    if ($myShare <= 0 && $friendShare <= 0) {
                        $validator->errors()->add('split_my_share', 'Enter at least one split share.');
                    }

                    if (abs(($myShare + $friendShare) - $total) > 0.05) {
                        $validator->errors()->add('split_my_share', 'Split shares must add up to the full expense total including GST.');
                    }
                }

                if (abs(($paidByMe + $paidByFriend) - $total) > 0.05) {
                    $validator->errors()->add('split_paid_by_me_amount', 'Actual paid amounts must add up to the full expense total.');
                }
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>|null
     */
    private function buildSplitData(array $validated, float $total): ?array
    {
        $multiSplits = collect($validated['splits'] ?? [])
            ->filter(fn ($s) => ! empty($s['friend_id']) && (int) $s['friend_id'] > 0)
            ->values();

        if ($multiSplits->isNotEmpty()) {
            $friendSharesTotal = round((float) $multiSplits->sum(fn ($s) => (float) ($s['friend_share'] ?? 0)), 2);
            $friendsPaidTotal = round((float) $multiSplits->sum(fn ($s) => (float) ($s['paid_by_friend_amount'] ?? 0)), 2);
            $myShare = round((float) ($validated['split_my_share'] ?? 0), 2);
            $paidByMe = round((float) ($validated['split_paid_by_me_amount'] ?? 0), 2);

            $paidMatchesTotal = abs(($paidByMe + $friendsPaidTotal) - $total) <= 0.05;
            $hasExplicitShares = ($myShare > 0 || $friendSharesTotal > 0);
            $isCombination = ! empty($validated['record_as_combination']) || ($paidMatchesTotal && ! $hasExplicitShares);

            if ($isCombination && ! $hasExplicitShares) {
                $myShare = null;
                $friendSharesTotal = null;
                $multiSplits = $multiSplits->map(function ($s) {
                    $paid = round((float) ($s['paid_by_friend_amount'] ?? 0), 2);
                    $s['friend_share'] = null;
                    $s['paid_by_friend_amount'] = $paid;

                    return $s;
                });
            } else {
                $myShare = round((float) ($validated['split_my_share'] ?? max(0, $total - $friendSharesTotal)), 2);
                $paidByMe = round((float) ($validated['split_paid_by_me_amount'] ?? max(0, $total - $friendsPaidTotal)), 2);
            }

            return [
                'friend_id' => (int) $multiSplits->first()['friend_id'],
                'my_share' => $myShare,
                'friend_share' => $friendSharesTotal,
                'paid_by_mode' => ($paidByMe > 0 && $friendsPaidTotal > 0) ? 'split' : ($paidByMe > 0 ? 'me' : 'friend'),
                'paid_by_me_amount' => $paidByMe,
                'paid_by_friend_amount' => $friendsPaidTotal,
                'multi_splits' => $multiSplits->map(fn ($s) => [
                    'friend_id' => (int) $s['friend_id'],
                    'friend_share' => $s['friend_share'] !== null ? round((float) $s['friend_share'], 2) : null,
                    'paid_by_friend_amount' => round((float) ($s['paid_by_friend_amount'] ?? 0), 2),
                    'payment_method' => $s['payment_method'] ?? null,
                ])->all(),
                'payment_method' => $multiSplits->first()['payment_method'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ];
        }

        $friendId = (int) ($validated['split_with_friend_id'] ?? 0);
        if ($friendId <= 0) {
            return null;
        }

        $mode = $validated['split_paid_by_type'] ?? 'me';
        $paidByMe = match ($mode) {
            'friend' => 0.0,
            'split' => round((float) ($validated['split_paid_by_me_amount'] ?? 0), 2),
            default => $total,
        };
        $paidByFriend = round($total - $paidByMe, 2);
        $myShare = round((float) ($validated['split_my_share'] ?? 0), 2);

        $hasExplicitShares = ($myShare > 0 || (isset($validated['split_friend_share']) && (float) $validated['split_friend_share'] > 0));
        $paidMatchesTotal = abs(($paidByMe + $paidByFriend) - $total) <= 0.05;
        $isCombination = ! empty($validated['record_as_combination']) || ($paidMatchesTotal && ! $hasExplicitShares);

        if ($isCombination && ! $hasExplicitShares) {
            $myShare = null;
            $friendShare = null;
        } else {
            $friendShare = round((float) ($validated['split_friend_share'] ?? ($total - $myShare)), 2);
        }

        return [
            'friend_id' => $friendId,
            'my_share' => $myShare,
            'friend_share' => $friendShare,
            'paid_by_mode' => $mode,
            'paid_by_me_amount' => $paidByMe,
            'paid_by_friend_amount' => $paidByFriend,
            'payment_method' => $validated['split_friend_payment_method'] ?? null,
            'multi_splits' => [
                [
                    'friend_id' => $friendId,
                    'friend_share' => $friendShare,
                    'paid_by_friend_amount' => $paidByFriend,
                ],
            ],
            'notes' => $validated['notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $splitData
     * @return array{0: string, 1: string, 2: int|null}
     */
    private function displayPayerFields(?array $splitData): array
    {
        if ($splitData === null) {
            return ['Me', 'me', null];
        }

        if (! empty($splitData['multi_splits']) && count($splitData['multi_splits']) > 1) {
            $friendNames = Friend::query()
                ->whereIn('id', collect($splitData['multi_splits'])->pluck('friend_id'))
                ->pluck('name')
                ->implode(', ');

            $paidByMe = (float) ($splitData['paid_by_me_amount'] ?? 0);
            $paidByFriends = (float) ($splitData['paid_by_friend_amount'] ?? 0);

            if ($paidByMe > 0 && $paidByFriends > 0) {
                return ["Split: You & {$friendNames}", 'split', (int) $splitData['friend_id']];
            } elseif ($paidByFriends > 0) {
                return [$friendNames, 'friend', (int) $splitData['friend_id']];
            } else {
                return ['Me', 'me', (int) $splitData['friend_id']];
            }
        }

        $friend = Friend::query()->find($splitData['friend_id']);

        return match ($splitData['paid_by_mode']) {
            'friend' => [$friend?->name ?? 'Friend', 'friend', $friend?->id],
            'split' => ['Split Payment', 'split', $friend?->id],
            default => ['Me', 'me', $friend?->id],
        };
    }

    public function calculateByCategory(Request $request): JsonResponse
    {
        $user = $request->user();
        $period = $request->get('period', 'month');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');
        $categoryId = $request->get('category_id');

        $today = Carbon::today();
        [$startDate, $endDate] = match ($period) {
            'day' => [$today->toDateString(), $today->toDateString()],
            'week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            'custom' => [$fromDate ?: $today->copy()->startOfMonth()->toDateString(), $toDate ?: $today->toDateString()],
            default => [null, null],
        };

        $query = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->with('category.parent');

        if ($startDate && $endDate) {
            $query->whereBetween('date', [$startDate, $endDate]);
        }

        if (! empty($categoryId) && $categoryId !== 'all') {
            $query->whereIn('category_id', ExpenseCategory::idsWithSubcategories((int) $categoryId));
        }

        $expenses = $query->get();
        $overallTotal = round($expenses->sum(fn ($e) => $e->totalAmount()), 2);

        // All categories: total by main category. One category chosen: show its subcategories separately.
        $oneCategoryChosen = ! empty($categoryId) && $categoryId !== 'all';
        $breakdown = $expenses->groupBy(fn ($e) => ($oneCategoryChosen ? $e->category?->label : $e->category?->mainName()) ?? 'No category')
            ->map(function ($group, $name) use ($overallTotal) {
                $sum = round($group->sum(fn ($e) => $e->totalAmount()), 2);
                $pct = $overallTotal > 0 ? round(($sum / $overallTotal) * 100, 1) : 0;

                return [
                    'category' => $name,
                    'count' => $group->count(),
                    'total' => $sum,
                    'percentage' => $pct,
                ];
            })->values();

        return response()->json([
            'status' => 'success',
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'overall_total' => $overallTotal,
            'transaction_count' => $expenses->count(),
            'breakdown' => $breakdown,
        ]);
    }

    public function breakdown(Request $request, OptionsService $options): View
    {
        $user = $request->user();
        $period = $request->get('period', 'all');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');

        [$startDate, $endDate] = $this->resolveDates($period, $fromDate, $toDate);

        // 1. Normal Expenses query (active & top-level)
        $expenseQuery = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->with(['category.parent', 'paidByFriend', 'friendSplits.friend']);

        if ($startDate && $endDate) {
            $expenseQuery->whereBetween('date', [$startDate, $endDate]);
        }

        $expenses = $expenseQuery->orderByDesc('date')->orderByDesc('created_at')->get();

        $regularExpenses = $expenses->where('is_voluntary', false);
        $voluntaryExpenses = $expenses->where('is_voluntary', true);
        $totalNormalSpend = round((float) $regularExpenses->sum(fn ($e) => $e->totalAmount()), 2);
        $totalVoluntarySpend = round((float) $voluntaryExpenses->sum(fn ($e) => $e->totalAmount()), 2);
        $totalBaseSpend = $totalNormalSpend;

        // Group by Month (e.g. "September 2026", "June 2026")
        $monthlyGroups = $expenses->groupBy(fn ($e) => $e->date->format('F Y'))->map(function ($group, $monthName) {
            $regularGroup = $group->where('is_voluntary', false);
            $voluntaryGroup = $group->where('is_voluntary', true);
            $monthTotal = round((float) $regularGroup->sum(fn ($e) => $e->totalAmount()), 2);
            $monthVoluntary = round((float) $voluntaryGroup->sum(fn ($e) => $e->totalAmount()), 2);
            $monthBase = $monthTotal;

            $categories = $regularGroup->groupBy(fn ($e) => $e->category?->mainName() ?? 'No category')->map(function ($cGroup, $cName) use ($monthTotal) {
                $cTotal = round((float) $cGroup->sum(fn ($e) => $e->totalAmount()), 2);

                return [
                    'name' => $cName,
                    'count' => $cGroup->count(),
                    'total' => $cTotal,
                    'percentage' => $monthTotal > 0 ? round(($cTotal / $monthTotal) * 100, 1) : 0,
                    'color' => $cGroup->first()->category?->mainCategory()->color ?? '#3b82f6',
                ];
            })->sortByDesc('total')->values();

            $payments = $regularGroup->groupBy(fn ($e) => $e->payment_method ?: 'Other')->map(function ($pGroup, $pMethod) {
                return [
                    'method' => $pMethod,
                    'count' => $pGroup->count(),
                    'total' => round((float) $pGroup->sum(fn ($e) => $e->totalAmount()), 2),
                ];
            })->sortByDesc('total')->values();

            return [
                'month' => $monthName,
                'total' => $monthTotal,
                'base' => $monthBase,
                'voluntary' => $monthVoluntary,
                'count' => $regularGroup->count(),
                'categories' => $categories,
                'payments' => $payments,
                'items' => $group,
            ];
        });

        // 2. Petrol Expenses Analysis for the Period
        $fuelQuery = FuelEntry::query()
            ->where('user_id', $user->id)
            ->with(['expense', 'vehicle']);

        if ($startDate && $endDate) {
            $fuelQuery->whereBetween('date', [$startDate, $endDate]);
        }

        $allFuelEntries = $fuelQuery->orderByDesc('date')->orderByDesc('created_at')->get();

        $totalPetrolCost = round((float) $allFuelEntries->sum('amount'), 2);
        $totalPetrolLitres = round((float) $allFuelEntries->sum('litres'), 2);

        // Split into Associated vs Unassociated
        $associatedFuel = $allFuelEntries->filter(fn ($f) => $f->expense_id !== null && $f->expense !== null);
        $unassociatedFuel = $allFuelEntries->filter(fn ($f) => $f->expense_id === null || $f->expense === null);

        $associatedTotal = round((float) $associatedFuel->sum('amount'), 2);
        $unassociatedTotal = round((float) $unassociatedFuel->sum('amount'), 2);

        // Overall category breakdown for the selected period
        $overallCategoryBreakdown = $regularExpenses->groupBy(fn ($e) => $e->category?->mainName() ?? 'No category')->map(function ($group, $name) use ($totalNormalSpend) {
            $catTotal = round((float) $group->sum(fn ($e) => $e->totalAmount()), 2);

            return [
                'name' => $name,
                'count' => $group->count(),
                'total' => $catTotal,
                'percentage' => $totalNormalSpend > 0 ? round(($catTotal / $totalNormalSpend) * 100, 1) : 0,
                'color' => $group->first()->category?->mainCategory()->color ?? '#3b82f6',
            ];
        })->sortByDesc('total')->values();

        // Overall payment method breakdown for the selected period
        $overallPaymentBreakdown = $regularExpenses->groupBy(fn ($e) => $e->payment_method ?: 'Other')->map(function ($group, $method) use ($totalNormalSpend) {
            $payTotal = round((float) $group->sum(fn ($e) => $e->totalAmount()), 2);

            return [
                'method' => $method,
                'count' => $group->count(),
                'total' => $payTotal,
                'percentage' => $totalNormalSpend > 0 ? round(($payTotal / $totalNormalSpend) * 100, 1) : 0,
            ];
        })->sortByDesc('total')->values();

        return view('finance.expenses.breakdown', compact(
            'period',
            'fromDate',
            'toDate',
            'totalNormalSpend',
            'totalBaseSpend',
            'totalVoluntarySpend',
            'monthlyGroups',
            'allFuelEntries',
            'totalPetrolCost',
            'totalPetrolLitres',
            'associatedFuel',
            'unassociatedFuel',
            'associatedTotal',
            'unassociatedTotal',
            'overallCategoryBreakdown',
            'overallPaymentBreakdown'
        ));
    }

    private function resolveDates(string $periodType, ?string $start, ?string $end, ?string $customMonth = null): array
    {
        $today = Carbon::today();

        if ($customMonth) {
            $m = Carbon::parse($customMonth.'-01');

            return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        }

        return match ($periodType) {
            'day', 'today' => [$today->toDateString(), $today->toDateString()],
            'week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            'custom' => [
                $start ?: $today->copy()->startOfMonth()->toDateString(),
                $end ?: $today->toDateString(),
            ],
            default => [
                $start ?: null,
                $end ?: null,
            ],
        };
    }
}
