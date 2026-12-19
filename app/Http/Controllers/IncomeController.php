<?php

namespace App\Http\Controllers;

use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\MoneyBack;
use App\Models\PlannedEntry;
use App\Services\AttachmentService;
use App\Services\AuditService;
use App\Services\CreditDebtLinkService;
use App\Services\CreditDebtUnlinkService;
use App\Services\EntryCopyService;
use App\Services\FinanceService;
use App\Services\IncomeCloseOutService;
use App\Services\MoneyBackService;
use App\Services\MonthFilter;
use App\Services\OptionsService;
use App\Services\RecurringEntries;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IncomeController extends Controller
{
    public function index(Request $request, IncomeCloseOutService $closeOut, RecurringEntries $recurringEntries)
    {
        $user = $request->user();
        $query = Income::where('user_id', $user->id)->with(['moneyBacks', 'attachments']);

        $dates = DateFilter::fromRequest($request);
        $dates->apply($query);
        $filters = array_map(fn (string $name): string => trim((string) $request->string($name)), ['search' => 'search', 'source' => 'source', 'payment_method' => 'payment_method']);
        if ($filters['search'] !== '') {
            $query->where(fn (Builder $query) => $query
                ->whereLike('description', "%{$filters['search']}%")
                ->orWhereLike('source', "%{$filters['search']}%")
                ->orWhereLike('payment_method', "%{$filters['search']}%")
                ->orWhereLike('notes', "%{$filters['search']}%"));
        }
        foreach (['source', 'payment_method'] as $column) {
            if ($filters[$column] !== '') {
                $query->whereRaw("LOWER(TRIM({$column})) = ?", [mb_strtolower($filters[$column])]);
            }
        }

        $periodDays = $closeOut->periodDays();
        $status = in_array($request->get('status'), [IncomeCloseOutService::STATE_OPEN, IncomeCloseOutService::STATE_CLOSED], true) ? $request->get('status') : null;

        // Open / Closed depend on tallies and the close-out period, so they are worked out per income
        $listQuery = (clone $query)->withSum('tallies as tallied_sum', 'allocated_amount');
        $all = (clone $listQuery)->get();
        $closeStates = $all->mapWithKeys(fn (Income $income): array => [$income->id => $closeOut->stateOf($income, $periodDays)]);

        // Tabs by payment method or by source; All is the default. The tabs follow the status, the status counts follow the tab
        $tabsBy = $request->get('by') === 'source' ? 'source' : 'method';
        $tab = is_string($request->get('tab')) && $request->get('tab') !== '' ? $request->get('tab') : null;
        $tabs = $this->incomeTabs($status === null ? $all : $all->filter(fn (Income $income): bool => $closeStates[$income->id]['state'] === $status), $tabsBy, $tab);
        if ($tab !== null) {
            $inTab = $all->filter(fn (Income $income): bool => $this->tabKeyOf($income, $tabsBy) === $tab)->pluck('id')->all();
            $query->whereKey($inTab);
            $listQuery->whereKey($inTab);
        }
        $statesInTab = $tab === null ? $closeStates : $closeStates->only($inTab);
        $statusCounts = [
            IncomeCloseOutService::STATE_OPEN => $statesInTab->where('state', IncomeCloseOutService::STATE_OPEN)->count(),
            IncomeCloseOutService::STATE_CLOSED => $statesInTab->where('state', IncomeCloseOutService::STATE_CLOSED)->count(),
        ];

        $ordered = (clone $listQuery)->orderByDesc('date')->orderByDesc('created_at');
        if ($status === null) {
            $incomes = $ordered->paginate(15)->withQueryString();
        } else {
            $matching = $ordered->get()->filter(fn (Income $income): bool => $closeStates[$income->id]['state'] === $status)->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $incomes = (new LengthAwarePaginator($matching->forPage($page, 15)->values(), $matching->count(), 15, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]))->withQueryString();
        }
        // What was kept: income less anything given back (Phase 2.5b)
        $totalAmount = round((float) (clone $query)->sum('amount') - (float) MoneyBack::query()
            ->whereIn('income_id', (clone $query)->reorder()->select('incomes.id'))
            ->where('kind', MoneyBack::KIND_GIVEN_BACK)
            ->sum('amount'), 2);

        $recurringLinks = $recurringEntries->menuLinks($user->id, 'income', $incomes->getCollection());

        // What was used, whatever the letter case
        $choices = collect(['source', 'payment_method'])->mapWithKeys(fn (string $column): array => [$column => Income::query()->where('user_id', $user->id)
            ->whereNotNull($column)->distinct()->orderBy($column)->pluck($column)->map(fn (string $name): string => trim($name))->filter()
            ->unique(fn (string $name): string => mb_strtolower($name))->values()]);

        return view('finance.income.index', compact('recurringLinks', 'incomes', 'totalAmount', 'dates', 'filters', 'choices', 'status', 'statusCounts', 'closeStates', 'periodDays', 'tabs', 'tabsBy', 'tab'));
    }

    /**
     * All, then Cash and UPI, then the others with the most money first.
     *
     * @param  Collection<int, Income>  $incomes
     * @return Collection<int, array{key: ?string, label: string, count: int, total: float}>
     */
    private function incomeTabs(Collection $incomes, string $by, ?string $current): Collection
    {
        $row = fn (?string $key, string $label, Collection $group): array => [
            'key' => $key,
            'label' => $label,
            'count' => $group->count(),
            'total' => round((float) $group->sum(fn (Income $income): float => $income->netAmount()), 2),
        ];
        $first = $by === 'method' ? ['cash' => 0, 'upi' => 1] : [];
        $tabs = $incomes->toBase()
            ->groupBy(fn (Income $income): string => $this->tabKeyOf($income, $by))
            ->map(fn (Collection $group, string|int $key): array => $row((string) $key, trim((string) ($by === 'source' ? $group->first()->source : $group->first()->payment_method)) ?: 'Not set', $group))
            ->values();
        // The open tab stays, also in a month without any
        if ($current !== null && ! $tabs->contains('key', $current)) {
            $tabs->push($row($current, Str::title($current), collect()));
        }

        return $tabs->sort(fn (array $a, array $b): int => [$first[$a['key']] ?? 9, $b['total'], $a['label']] <=> [$first[$b['key']] ?? 9, $a['total'], $b['label']])
            ->prepend($row(null, 'All', $incomes->toBase()))
            ->values();
    }

    /**
     * "Cash" and "cash " are the same tab.
     */
    private function tabKeyOf(Income $income, string $by): string
    {
        return mb_strtolower(trim((string) ($by === 'source' ? $income->source : $income->payment_method))) ?: 'not set';
    }

    public function create(Request $request, OptionsService $options, EntryCopyService $copies)
    {
        $paymentMethods = $options->names('payment_method');
        $incomeSources = $options->names('income_source');

        // Duplicate (?from=) and Add again (?recurring=) open the form filled in
        $prefill = $copies->income($request);

        return view('finance.income.create', compact('paymentMethods', 'incomeSources', 'prefill'));
    }

    public function store(Request $request, AttachmentService $attachments)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'category_id' => 'nullable|exists:income_categories,id',
            'source' => 'required|string|max:100',
            'date' => 'required|date',
            'time' => 'nullable',
            'payment_method' => 'required|string',
            'tally_mode' => 'nullable|in:tally_current,tally_future,separate',
            'keep_separate' => 'nullable|boolean',
            'description' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            ...AttachmentService::rules(),
        ]);

        $dailyRecord = DailyRecord::firstOrCreate([
            'user_id' => $request->user()->id,
            'record_date' => $validated['date'],
        ]);

        $income = Income::create([
            'user_id' => $request->user()->id,
            'daily_record_id' => $dailyRecord->id,
            'category_id' => $validated['category_id'] ?? null,
            'amount' => $validated['amount'],
            'source' => $validated['source'],
            'date' => $validated['date'],
            'time' => $validated['time'] ?? Carbon::now()->format('H:i'),
            'payment_method' => $validated['payment_method'],
            'tally_mode' => $validated['tally_mode'] ?? 'separate',
            'keep_separate' => $request->boolean('keep_separate'),
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditService::log('income', $income->id, 'created', null, $income->toArray(), 'Income created');
        $attachments->syncFromRequest($request, $income);
        PlannedEntry::markReal($request->user()->id, 'income', $request->input('planned_id'));

        if ($request->boolean('add_another')) {
            return redirect()->route('income.create')->with('success', 'Income recorded. Add the next one.');
        }

        return redirect()->route('income.index')->with('success', 'Income recorded successfully!');
    }

    public function edit(Income $income, FinanceService $financeService, OptionsService $options, CreditDebtLinkService $creditLinkService)
    {
        if ($income->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $financeService->canEdit('income', $income)) {
            return redirect()->route('income.index')->with('error', '🔒 This income record is locked.');
        }

        $paymentMethods = $options->names('payment_method');
        $incomeSources = $options->names('income_source');
        $creditLinked = $creditLinkService->describeCreditFor($income);
        $income->load('tallies.expense');

        return view('finance.income.edit', compact('income', 'paymentMethods', 'incomeSources', 'creditLinked'));
    }

    public function update(Request $request, Income $income, FinanceService $financeService, CreditDebtLinkService $creditLinkService, AttachmentService $attachments)
    {
        if ($income->user_id !== auth()->id()) {
            abort(403);
        }

        if (! $financeService->canEdit('income', $income)) {
            return redirect()->route('income.index')->with('error', '🔒 This income record is locked.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'category_id' => 'nullable|exists:income_categories,id',
            'source' => 'required|string|max:100',
            'date' => 'required|date',
            'time' => 'nullable',
            'payment_method' => 'required|string',
            'tally_mode' => 'nullable|in:tally_current,tally_future,separate',
            'keep_separate' => 'nullable|boolean',
            'description' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            ...AttachmentService::rules(),
            'reason' => 'nullable|string|max:255',
        ]);
        app(MoneyBackService::class)->assertAmountCoversMoneyBack($income, round((float) $validated['amount'], 2));

        $oldValues = $income->only(['amount', 'source', 'date', 'payment_method', 'tally_mode']);
        $valuesBeforeEdit = [
            'payment_method' => $income->payment_method,
            'date' => $income->date?->toDateString(),
            'amount' => (float) $income->amount,
        ];
        $income->update([
            'amount' => $validated['amount'],
            'category_id' => array_key_exists('category_id', $validated) ? $validated['category_id'] : $income->category_id,
            'source' => $validated['source'],
            'date' => $validated['date'],
            'time' => $validated['time'] ?? $income->time,
            'payment_method' => $validated['payment_method'],
            'tally_mode' => $validated['tally_mode'] ?? 'separate',
            'keep_separate' => $request->boolean('keep_separate'),
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditService::log(
            module: 'income',
            recordId: $income->id,
            action: 'updated',
            oldValues: $oldValues,
            newValues: $income->only(['amount', 'source', 'date', 'payment_method', 'tally_mode']),
            reason: $request->input('reason', 'Updated by user')
        );
        $attachments->syncFromRequest($request, $income);

        // Only when the user confirmed "update both places" in the prompt
        $syncSummary = $creditLinkService->syncCreditFromRecord(
            $income->fresh(),
            $valuesBeforeEdit,
            $creditLinkService->requestedFields($request->input('sync_linked', []))
        );

        return redirect()->route('income.index')->with('success', trim('Income record updated! '.implode(' ', $syncSummary)));
    }

    public function show(Request $request, Income $income, IncomeCloseOutService $closeOut): View
    {
        if ($income->user_id !== $request->user()->id) {
            abort(403);
        }

        $income->load([
            'category',
            'moneyBacks',
            'tallies.expense.category',
            'tallies.expense.incomeTallies.income',
            'tallies.expense.friendSplit.friend',
            'tallies.expense.friendSplits.friend',
        ]);

        $monthFilter = MonthFilter::fromRequest($request, $income->date);
        $showFullyTallied = $request->boolean('show_tallied');
        $rawSelectedIds = $request->query('selected');
        $selectedExpenseIds = collect(is_string($rawSelectedIds) ? explode(',', $rawSelectedIds) : [])
            ->merge((array) $request->old('expense_ids', []))
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        $monthExpenses = $this->tallyCandidatesQuery($request, $income)
            ->whereBetween('date', $monthFilter->dateRange())
            ->with(['category', 'expenseGroup', 'incomeTallies.income', 'friendSplit.friend', 'friendSplits.friend', 'moneyBacks'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->each(fn (Expense $expense) => $this->annotateTallyState($expense));

        $fullyTalliedCount = $monthExpenses->where('is_selectable', false)->count();
        $expenseOptions = $showFullyTallied
            ? $monthExpenses
            : $monthExpenses->where('is_selectable', true)->values();

        $selectedInOtherMonths = $selectedExpenseIds->isEmpty()
            ? collect()
            : $this->tallyCandidatesQuery($request, $income)
                ->whereIn('id', $selectedExpenseIds)
                ->whereNotBetween('date', $monthFilter->dateRange())
                ->with(['category', 'incomeTallies.income'])
                ->orderBy('date')
                ->orderBy('id')
                ->get()
                ->each(fn (Expense $expense) => $this->annotateTallyState($expense))
                ->where('is_selectable', true)
                ->values();

        $unpaidInOtherMonths = $this->tallyCandidatesQuery($request, $income)
            ->whereNotBetween('date', $monthFilter->dateRange())
            ->select(['id', 'date', 'amount', 'gst_amount'])
            ->withSum('incomeTallies as tallied_sum', 'allocated_amount')
            ->with('moneyBacks')
            ->get()
            ->filter(fn (Expense $expense): bool => round($expense->netAmount() - (float) $expense->tallied_sum, 2) > 0)
            ->groupBy(fn (Expense $expense): string => $expense->date->format('Y-m'))
            ->sortKeys()
            ->map(fn ($expenses, string $month): array => [
                'month' => $month,
                'label' => MonthFilter::parse($month)?->format('M Y') ?? $month,
                'count' => $expenses->count(),
            ])
            ->values();

        return view('finance.income.show', [
            'income' => $income,
            'expenses' => $expenseOptions,
            'monthFilter' => $monthFilter,
            'showFullyTallied' => $showFullyTallied,
            'fullyTalliedCount' => $fullyTalliedCount,
            'selectedExpenseIds' => $selectedExpenseIds->all(),
            'selectedInOtherMonths' => $selectedInOtherMonths,
            'unpaidInOtherMonths' => $unpaidInOtherMonths,
            'talliedTotal' => $income->talliedAmount(),
            'untalliedTotal' => $income->untalliedAmount(),
            'closeState' => $closeOut->stateOf($income),
            'closePeriodDays' => $closeOut->periodDays(),
            'linkableAdjustments' => $closeOut->linkableAdjustments($request->user(), $income),
            'registerTracksMethod' => $closeOut->registerTracks($request->user(), $income),
            'earliestAdjustmentDate' => $closeOut->earliestAdjustmentDate(),
        ]);
    }

    /**
     * Expenses this income may be tallied against, excluding ones it already covers.
     *
     * @return Builder<Expense>
     */
    private function tallyCandidatesQuery(Request $request, Income $income): Builder
    {
        return Expense::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->where('is_approximate', false) // tallied once the real amount is known
            ->where('payment_method', $income->payment_method)
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->whereDoesntHave('incomeTallies', fn ($q) => $q->where('income_id', $income->id));
    }

    /**
     * Sets the tally fields the tally page reads: total_tallied_amount,
     * available_to_tally, is_selectable and tally_badge.
     */
    private function annotateTallyState(Expense $expense): void
    {
        $totalTallied = (float) $expense->incomeTallies->sum('allocated_amount');

        $expense->total_tallied_amount = $totalTallied;
        // Refunds and money paid back leave less to tally (Phase 2.5b)
        $netAmount = $expense->netAmount();
        $expense->available_to_tally = round(max(0, $netAmount - $totalTallied), 2);

        if ($totalTallied >= $netAmount && $expense->totalAmount() > 0) {
            $expense->is_selectable = false;
            $otherSource = $expense->incomeTallies->first()?->income?->source ?? 'another income';
            $expense->tally_badge = 'Fully tallied under '.$otherSource.' (₹'.number_format($totalTallied, 2).')';
        } elseif ($totalTallied > 0) {
            $expense->is_selectable = true;
            $expense->tally_badge = 'Partially tallied';
        } else {
            $expense->is_selectable = true;
            $expense->tally_badge = 'Untallied';
        }
    }

    public function tallyExpense(Request $request, Income $income, IncomeCloseOutService $closeOut): RedirectResponse
    {
        if ($income->user_id !== $request->user()->id) {
            abort(403);
        }

        $isBulk = $request->has('expense_ids');
        $closeOut->assertOpenForTally($income, $isBulk ? 'expense_ids' : 'expense_id');
        $validated = $isBulk
            ? $request->validate([
                'expense_ids' => ['required', 'array', 'min:1'],
                'expense_ids.*' => ['required', 'integer', 'distinct', 'exists:expenses,id'],
                'confirm_partial' => ['nullable', 'boolean'],
                'notes' => ['nullable', 'string'],
            ])
            : $request->validate([
                'expense_id' => ['required', 'exists:expenses,id'],
                'allocated_amount' => ['required', 'numeric', 'min:0.01'],
                'notes' => ['nullable', 'string'],
            ]);

        $expenseIds = $isBulk
            ? array_map('intval', $validated['expense_ids'])
            : [(int) $validated['expense_id']];

        $result = DB::transaction(function () use ($request, $income, $expenseIds, $isBulk, $validated): array {
            $lockedIncome = Income::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($income->id);
            $expenses = Expense::query()
                ->where('user_id', $request->user()->id)
                ->whereNull('parent_id')
                ->where('is_voluntary', false)
                ->where('is_approximate', false)
                ->where('payment_method', $lockedIncome->payment_method)
                ->where(fn ($query) => $query->whereNull('is_archived')->orWhere('is_archived', false))
                ->whereIn('id', $expenseIds)
                ->with('incomeTallies')
                ->orderBy('date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($expenses->count() !== count(array_unique($expenseIds))) {
                throw ValidationException::withMessages([
                    ($isBulk ? 'expense_ids' : 'expense_id') => 'Choose only your own active, non-voluntary expenses that match this income’s payment method.',
                ]);
            }

            $incomeAvailable = round($lockedIncome->untalliedAmount(), 2);
            $allowPartial = $isBulk && $request->boolean('confirm_partial');
            $incomeLeft = $incomeAvailable;
            $allocations = [];
            $totalToTally = 0.0;
            foreach ($expenses as $expense) {
                if ($expense->incomeTallies->contains('income_id', $lockedIncome->id)) {
                    throw ValidationException::withMessages([
                        ($isBulk ? 'expense_ids' : 'expense_id') => 'This income is already tallied against a selected expense.',
                    ]);
                }

                $availableAmount = round($expense->untalliedAmount(), 2);
                $allocatedAmount = $isBulk ? $availableAmount : (float) $validated['allocated_amount'];

                // Oldest expenses are covered first; the one that exceeds the income gets what is left.
                if ($allowPartial && $availableAmount > 0) {
                    if ($incomeLeft <= 0) {
                        throw ValidationException::withMessages([
                            'expense_ids' => 'The income runs out before every selected expense is reached. Select fewer expenses.',
                        ]);
                    }

                    $allocatedAmount = min($availableAmount, $incomeLeft);
                    $incomeLeft = round($incomeLeft - $allocatedAmount, 2);
                }

                if ($allocatedAmount <= 0 || $allocatedAmount > $availableAmount + 0.01) {
                    throw ValidationException::withMessages([
                        ($isBulk ? 'expense_ids' : 'allocated_amount') => 'A selected expense does not have enough untallied amount available.',
                    ]);
                }

                $allocations[] = [$expense, round($allocatedAmount, 2)];
                $totalToTally += $allocatedAmount;
            }

            if ($totalToTally > $incomeAvailable + 0.01) {
                throw ValidationException::withMessages([
                    ($isBulk ? 'expense_ids' : 'allocated_amount') => 'The selected amount is greater than the income amount still available to tally.',
                ]);
            }

            foreach ($allocations as [$expense, $allocatedAmount]) {
                IncomeExpenseTally::query()->create([
                    'user_id' => $request->user()->id,
                    'income_id' => $lockedIncome->id,
                    'expense_id' => $expense->id,
                    'allocated_amount' => $allocatedAmount,
                    'notes' => $validated['notes'] ?? null,
                ]);
            }

            return ['count' => count($allocations), 'amount' => round($totalToTally, 2)];
        });

        if (! $isBulk) {
            return back()->with('success', 'Expense tallied against income for ₹'.number_format($result['amount'], 2).'.');
        }

        // Return to the month being viewed, without the now-tallied selection.
        $returnMonth = MonthFilter::parse((string) $request->input('month', ''))?->format('Y-m');

        return redirect()
            ->route('income.show', array_filter([
                'income' => $income,
                'month' => $returnMonth,
                'show_tallied' => $request->boolean('show_tallied') ? 1 : null,
            ]))
            ->with('success', $result['count'].' expenses tallied against income for ₹'.number_format($result['amount'], 2).'.');
    }

    public function untallyExpense(Request $request, Income $income, IncomeExpenseTally $tally, IncomeCloseOutService $closeOut): RedirectResponse
    {
        if ($income->user_id !== $request->user()->id || $tally->income_id !== $income->id) {
            abort(403);
        }

        if ($closeOut->isClosed($income)) {
            return back()->with('error', 'This income is closed. Reopen it to change its tally.');
        }

        $tally->delete();

        return back()->with('success', 'Expense tally removed.');
    }

    /**
     * Close the income as Kept or Unaccounted. The register changes only with "add an adjustment".
     */
    public function close(Request $request, Income $income, IncomeCloseOutService $closeOut): RedirectResponse
    {
        if ($income->user_id !== $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'outcome' => ['required', 'in:'.Income::OUTCOME_KEPT.','.Income::OUTCOME_UNACCOUNTED],
            'note' => ['nullable', 'string', 'max:255'],
            'adjustment' => ['nullable', 'in:'.IncomeCloseOutService::ADJUSTMENT_NONE.','.IncomeCloseOutService::ADJUSTMENT_LINK.','.IncomeCloseOutService::ADJUSTMENT_ADD],
            'adjustment_date' => ['nullable', 'date'],
        ]);

        $closed = $closeOut->close($income, $request->user(), $validated);
        $message = 'Income closed as '.($closed->close_outcome === Income::OUTCOME_KEPT ? 'Kept' : 'Unaccounted').'.';
        if ($closed->close_adjustment_amount !== null) {
            $message .= ' Register adjustment of ₹'.number_format((float) $closed->close_adjustment_amount, 2).' added on '.$closed->close_adjustment_date->format('d M Y').'.';
        } elseif ($closed->close_adjustment_date !== null) {
            $message .= ' Linked to the register adjustment on '.$closed->close_adjustment_date->format('d M Y').'.';
        }

        return redirect()->route('income.show', $income)->with('success', $message);
    }

    /**
     * Reopen a closed income to tally more. It will not close by itself again.
     */
    public function reopen(Request $request, Income $income, IncomeCloseOutService $closeOut): RedirectResponse
    {
        if ($income->user_id !== $request->user()->id) {
            abort(403);
        }

        $hadAdjustment = $income->close_adjustment_amount !== null;
        $closeOut->reopen($income, $request->user());

        return back()->with('success', 'Income reopened: tally more, then close it again. It will not close by itself again.'.($hadAdjustment ? ' The register adjustment it added was removed.' : ''));
    }

    public function destroy(Request $request, Income $income, FinanceService $financeService, CreditDebtUnlinkService $unlinkService): RedirectResponse
    {
        if ($income->user_id !== auth()->id()) {
            abort(403);
        }

        // Same rule as editing: locked / out-of-window records can't be removed either
        if (! $financeService->canEdit('income', $income)) {
            return redirect()->route('income.index')->with('error', '🔒 This income record is locked and cannot be deleted.');
        }

        $choice = $unlinkService->deleteChoiceFor($income, $request, route('income.destroy', $income), $request->only(['reason']));
        if ($choice) {
            return back()->with('link_choice', $choice);
        }

        DB::transaction(function () use ($request, $income, $unlinkService): void {
            $unlinkService->beforeRecordDeleted($income, $request->input(CreditDebtUnlinkService::FIELD), false);
            AuditService::log('income', $income->id, 'deleted', $income->toArray(), null, $request->input('reason', 'Deleted by user'));
            // Its tallies against expenses go with it, so expenses don't stay "tallied" by a deleted income
            $income->tallies()->delete();
            $income->delete();
        });

        return redirect()->route('income.index')->with('success', 'Income record deleted.');
    }
}
