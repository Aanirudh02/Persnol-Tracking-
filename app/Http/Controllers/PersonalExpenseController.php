<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\FamilyMember;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpenseGroup;
use App\Models\PlannedEntry;
use App\Services\ApproximateExpenseService;
use App\Services\AttachmentService;
use App\Services\CategoryTabsService;
use App\Services\CloudinaryService;
use App\Services\CreditDebtLinkService;
use App\Services\CreditDebtUnlinkService;
use App\Services\EntryCopyService;
use App\Services\ExpenseClassificationService;
use App\Services\ExpenseDeletionService;
use App\Services\ExpenseFormInput;
use App\Services\ExpenseGroupingService;
use App\Services\ExpenseListQuery;
use App\Services\KeptChangeService;
use App\Services\MoneyBackService;
use App\Services\OptionsService;
use App\Services\PersonalPayerService;
use App\Services\RecurringEntries;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonalExpenseController extends Controller
{
    public function index(Request $request, OptionsService $options, CategoryTabsService $categoryTabs, ExpenseListQuery $listQuery): View
    {
        $user = $request->user();

        $status = $request->get('status', 'active');
        $activeCount = PersonalExpense::where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->count();
        $archivedCount = PersonalExpense::withTrashed()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('is_archived', true)->orWhereNotNull('deleted_at'))
            ->count();

        $query = $listQuery->personal($user->id, $request)
            ->with([
                'category.parent',
                'attachments',
                'linkedExpense',
                'payers',
                'moneyBacks',
                'personalExpenseGroup.personalExpenses.category.parent',
                'personalExpenseGroup.personalExpenses.paymentLines',
                'paymentLines',
            ]);

        $dates = DateFilter::fromRequest($request);

        // Settled ones and those in an archived category are listed but not in the totals, like on every page
        $inTotals = fn (Builder $query): Builder => $status === 'archived' ? clone $query : (clone $query)->where('is_closed', false)->inLiveCategory();

        // Counted before the category is applied, so every category keeps its tab
        $countsByCategory = (clone $query)->toBase()->selectRaw('category_id, COUNT(*) as entries')->groupBy('category_id')->pluck('entries', 'category_id')->all();
        $tabs = $categoryTabs->build(
            PersonalExpenseCategory::class,
            $countsByCategory,
            $this->netByCategory($inTotals($query)->where('is_voluntary', $request->boolean('voluntary_only'))),
            $request->query('category_id')
        );
        $query->inCategory($request->query('category_id'));

        // What "Select all N results" would pick
        $bulkTotal = (float) (clone $query)->sum(DB::raw('amount + gst_amount'));
        $expenses = (clone $query)->orderByDesc('date')->orderByDesc('created_at')->paginate(20)->withQueryString();

        // Metrics calculations (based on active expenses in filter)
        // Totals use the net cost: refunds and money paid back come off (Phase 2.5b)
        $metricQuery = $inTotals($query);
        $totalAmount = $this->netSum((clone $metricQuery)->where('is_voluntary', false));
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();
        $monthAmount = $this->netSum(PersonalExpense::query()
            ->countedFor($user->id)
            ->whereBetween('date', [$monthStart, $monthEnd]));
        $notCounted = round($this->netSum((clone $query)->where('is_voluntary', false)) - $totalAmount, 2);
        $voluntaryAmount = $this->netSum((clone $metricQuery)->where('is_voluntary', true));

        // Dynamic categories & Payment methods
        $categories = PersonalExpenseCategory::query()->selectableFor($user->id)->get();
        // Default categories are seeded once (migration / new user), not on every visit

        $paymentMethods = $options->names('payment_method');
        $familyMembers = FamilyMember::query()
            ->where('user_id', $user->id)
            ->orderBy('name')
            ->get();

        $expenseGroups = PersonalExpenseGroup::query()->where('user_id', $user->id)->orderBy('name')->get();

        $recurringLinks = app(RecurringEntries::class)->menuLinks($user->id, 'personal', $expenses->getCollection()->concat($expenses->getCollection()->pluck('personalExpenseGroup.expenses')->filter()->flatten()));

        return view('finance.personal_expenses.index', compact(
            'recurringLinks',
            'bulkTotal',
            'expenseGroups',
            'tabs',
            'expenses',
            'categories',
            'paymentMethods',
            'familyMembers',
            'totalAmount',
            'monthAmount',
            'notCounted',
            'voluntaryAmount',
            'dates',
            'status',
            'activeCount',
            'archivedCount'
        ));
    }

    /**
     * Add personal expense page (same layout as Add expense).
     */
    public function create(Request $request, OptionsService $options, EntryCopyService $copies): View
    {
        return view('finance.personal_expenses.create', [
            ...$this->formOptions($request, $options),
            // Duplicate (?from=) and Add again (?recurring=) open the form filled in
            'copiedValues' => $copies->expenseValues($request, 'personal'),
        ]);
    }

    /**
     * Edit personal expense page.
     */
    public function edit(Request $request, PersonalExpense $personalExpense, OptionsService $options): View
    {
        if ($personalExpense->user_id !== $request->user()->id) {
            abort(403);
        }

        $personalExpense->load(['attachments', 'paymentLines', 'payers']);

        return view('finance.personal_expenses.edit', array_merge($this->formOptions($request, $options, $personalExpense->category_id), [
            'expense' => $personalExpense,
        ]));
    }

    /**
     * Choices the add and edit pages offer.
     *
     * @return array{categories: Collection<int, PersonalExpenseCategory>, paymentMethods: array<int, string>, familyMembers: Collection<int, FamilyMember>, myPartDefault: string}
     */
    private function formOptions(Request $request, OptionsService $options, ?int $currentCategoryId = null): array
    {
        return [
            'categories' => PersonalExpenseCategory::query()->usableBy($request->user()->id)->where(fn ($query) => $query->where('is_archived', false)->orWhere('id', $currentCategoryId))->orderBy('name')->get(),
            'paymentMethods' => $options->names('payment_method'),
            'familyMembers' => FamilyMember::query()->where('user_id', $request->user()->id)->orderBy('name')->get(),
            'myPartDefault' => app(PersonalPayerService::class)->defaultChoice($request->user()->id),
        ];
    }

    /**
     * One personal expense with its money back (change, refund, paid back) and "To be paid back by".
     */
    public function show(Request $request, PersonalExpense $personalExpense): View
    {
        if ($personalExpense->user_id !== $request->user()->id) {
            abort(403);
        }

        $personalExpense->load(['category.parent', 'moneyBacks', 'linkedExpense', 'attachments', 'payers']);

        return view('finance.personal_expenses.show', ['expense' => $personalExpense]);
    }

    public function store(Request $request, CloudinaryService $cloudinary, AttachmentService $attachments, ExpenseFormInput $formInput, PersonalPayerService $payers, KeptChangeService $keptChange): RedirectResponse
    {
        $user = $request->user();
        app(ApproximateExpenseService::class)->assertCanBeReplaced($user->id, $request->input('approx'));
        $formInput->dropOffRows($request);
        $payers->dropOtherRows($request);

        $validated = $request->validate([
            'category_id' => ['required', PersonalExpenseCategory::usableRule($user->id)],
            'amount' => 'required|numeric|min:0.01',
            'gst_amount' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i,H:i:s',
            'description' => 'nullable|string|max:255',
            'payment_method' => 'nullable|string|max:100',
            'change_received' => $request->boolean('has_change') ? 'required|numeric|gt:0' : 'nullable|numeric|min:0',
            'change_method' => 'nullable|string|max:50',
            'done_by' => 'nullable|string|max:100',
            'done_to' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:5120',
            ...AttachmentService::rules(),
            'classification' => ['nullable', 'string', app(ExpenseClassificationService::class)->rule($request->user()->id)],
            'is_voluntary' => 'nullable|boolean',
            'record_as_normal_expense' => 'nullable|boolean',
            'my_part' => 'nullable|string|in:'.implode(',', PersonalPayerService::MY_PART_CHOICES),
            'new_subcategory' => 'nullable|string|max:80',
            'amount_change_note' => 'nullable|string|max:255',
        ], [
            'category_id.required' => 'Pick a category.',
            'change_received.required' => 'Enter the change you got back, or turn Change received off.',
            'change_received.gt' => 'Enter the change you got back, or turn Change received off.',
        ]);
        $bill = round((float) $validated['amount'] + (float) ($validated['gst_amount'] ?? 0), 2);
        $paymentLines = $this->paymentLinesFrom($request, $bill);
        $people = $payers->linesFrom($request, $bill);
        if (filled($validated['new_subcategory'] ?? null)) {
            $validated['category_id'] = $formInput->subcategoryFor('personal', (int) $validated['category_id'], $validated['new_subcategory'], $user->id)->id;
        }

        $keptBy = $keptChange->keeperFrom($request);
        $receiptImage = $request->hasFile('receipt_image')
            ? $cloudinary->upload($request->file('receipt_image'), 'receipts')
            : null;

        // Everything of one expense is saved, or nothing
        [$myPart, $kept] = DB::transaction(function () use ($request, $validated, $user, $paymentLines, $people, $receiptImage, $attachments, $payers, $keptChange, $keptBy): array {
            $personalExpense = PersonalExpense::create([
                'user_id' => $user->id,
                'category_id' => $validated['category_id'],
                'amount' => $validated['amount'],
                'gst_amount' => $validated['gst_amount'] ?? 0,
                'date' => $validated['date'],
                'time' => $validated['time'] ?? now()->format('H:i'),
                'description' => $validated['description'] ?? null,
                ...self::paymentFields($validated, $paymentLines),
                'done_by' => ! empty($validated['done_by']) ? $validated['done_by'] : 'Me',
                ...($people ? $payers->recordFields($people) : []),
                'done_to' => $validated['done_to'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'receipt_image' => $receiptImage,
                'classification' => app(ExpenseClassificationService::class)->nameOf($validated['classification'] ?? 'necessary', $request->user()->id),
                'is_voluntary' => $request->boolean('is_voluntary'),
                'is_archived' => false,
                'amount_change_note' => $validated['amount_change_note'] ?? null,
            ]);

            $attachments->syncFromRequest($request, $personalExpense);
            $this->savePaymentLines($personalExpense, $paymentLines ?? collect());
            $payers->save($personalExpense, $people ?? collect());
            $myPart = $payers->applyMyPart($request, $personalExpense);
            $kept = $keptChange->fromPersonal($personalExpense, $keptBy, $request->boolean('change_is_income'));
            PlannedEntry::markReal($user->id, 'personal', $request->input('planned_id'));
            $request->attributes->set('saved_expenses', collect([$personalExpense]));
            app(ApproximateExpenseService::class)->replace($user->id, $request->input('approx'), collect([$personalExpense]));

            return [$myPart, $kept];
        });

        return redirect()->route($request->boolean('add_another') ? 'personal-expenses.create' : 'personal-expenses.index')->with('success', trim('Personal expense recorded successfully! '.$myPart.' '.$kept));
    }

    public function update(Request $request, PersonalExpense $personalExpense, CloudinaryService $cloudinary, CreditDebtLinkService $creditLinkService, AttachmentService $attachments, ExpenseFormInput $formInput, PersonalPayerService $payers): RedirectResponse
    {
        abort_if($personalExpense->user_id !== auth()->id(), 403);
        $formInput->dropOffRows($request);
        $payers->dropOtherRows($request);

        $valuesBeforeEdit = [
            'payment_method' => $personalExpense->payment_method,
            'date' => $personalExpense->date?->toDateString(),
            'amount' => (float) $personalExpense->amount,
        ];

        $validated = $request->validate([
            'category_id' => ['required', PersonalExpenseCategory::usableRule($request->user()->id)],
            'amount' => 'required|numeric|min:0.01',
            'gst_amount' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i,H:i:s',
            'description' => 'nullable|string|max:255',
            'payment_method' => 'nullable|string|max:100',
            'change_received' => $request->boolean('has_change') ? 'required|numeric|gt:0' : 'nullable|numeric|min:0',
            'change_method' => 'nullable|string|max:50',
            'done_by' => 'nullable|string|max:100',
            'done_to' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:5120',
            ...AttachmentService::rules(),
            'classification' => ['nullable', 'string', app(ExpenseClassificationService::class)->rule($request->user()->id)],
            'is_voluntary' => 'nullable|boolean',
            'record_as_normal_expense' => 'nullable|boolean',
            'my_part' => 'nullable|string|in:'.implode(',', PersonalPayerService::MY_PART_CHOICES),
            'new_subcategory' => 'nullable|string|max:80',
            'amount_change_note' => 'nullable|string|max:255',
        ], [
            'category_id.required' => 'Pick a category.',
            'change_received.required' => 'Enter the change you got back, or turn Change received off.',
            'change_received.gt' => 'Enter the change you got back, or turn Change received off.',
        ]);
        $bill = round((float) $validated['amount'] + (float) ($validated['gst_amount'] ?? 0), 2);
        $paymentLines = $this->paymentLinesFrom($request, $bill);
        $people = $payers->linesFrom($request, $bill);
        if (filled($validated['new_subcategory'] ?? null)) {
            $validated['category_id'] = $formInput->subcategoryFor('personal', (int) $validated['category_id'], $validated['new_subcategory'], $request->user()->id)->id;
        }
        app(MoneyBackService::class)->assertAmountCoversMoneyBack($personalExpense, $bill);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = $cloudinary->upload($request->file('receipt_image'), 'receipts');
        }

        $syncSummary = DB::transaction(function () use ($request, $validated, $personalExpense, $paymentLines, $people, $attachments, $payers, $creditLinkService, $valuesBeforeEdit): array {
            $personalExpense->update([
                'category_id' => $validated['category_id'],
                'amount' => $validated['amount'],
                'gst_amount' => $validated['gst_amount'] ?? 0,
                'date' => $validated['date'],
                'time' => $validated['time'] ?? $personalExpense->time ?? now()->format('H:i'),
                'description' => $validated['description'] ?? null,
                ...self::paymentFields($validated, $paymentLines),
                'done_by' => ! empty($validated['done_by']) ? $validated['done_by'] : 'Me',
                ...($people ? $payers->recordFields($people) : []),
                'done_to' => $validated['done_to'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'receipt_image' => $validated['receipt_image'] ?? $personalExpense->receipt_image,
                'classification' => isset($validated['classification']) ? app(ExpenseClassificationService::class)->nameOf($validated['classification'], $request->user()->id) : $personalExpense->classification,
                'is_voluntary' => $request->boolean('is_voluntary'),
                'amount_change_note' => array_key_exists('amount_change_note', $validated) ? $validated['amount_change_note'] : $personalExpense->amount_change_note,
            ]);
            $categoryChanged = $personalExpense->wasChanged('category_id');
            $personalExpense->unsetRelation('category');

            $attachments->syncFromRequest($request, $personalExpense);
            // Forms that do not show the row (no add_group_expense sent) leave the lines as they are
            if ($request->has('add_group_expense')) {
                $this->savePaymentLines($personalExpense, $paymentLines ?? collect());
            }
            if ($request->has('has_people')) {
                $payers->save($personalExpense, $people ?? collect());
            }
            $payers->applyMyPart($request, $personalExpense, $categoryChanged);

            // Only when the user confirmed "update both places" in the prompt
            return $creditLinkService->syncCreditFromRecord(
                $personalExpense->fresh(),
                $valuesBeforeEdit,
                $creditLinkService->requestedFields($request->input('sync_linked', []))
            );
        });

        return redirect()->route('personal-expenses.index')->with('success', trim('Personal expense updated. '.implode(' ', $syncSummary)));
    }

    public function group(Request $request, ExpenseGroupingService $grouping): RedirectResponse
    {
        $validated = $request->validate([
            'expense_ids' => 'required|array|min:2',
            'expense_ids.*' => 'integer|exists:personal_expenses,id',
            'name' => 'nullable|string|max:255',
        ]);

        $expenses = PersonalExpense::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('personal_expense_group_id')
            ->whereIn('id', $validated['expense_ids'])
            ->get();

        if ($expenses->count() !== count(array_unique($validated['expense_ids']))) {
            return back()->withInput()->with('error', 'Select at least two of your own personal expenses that are not already in a group.');
        }

        $grouping->create('personal', $request->user()->id, $expenses, $validated['name'] ?? null);

        return redirect()->route('personal-expenses.index')->with('success', 'Personal expenses grouped successfully.');
    }

    public function unassignedExpenses(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->input('q', ''));

        $query = PersonalExpense::query()
            ->where('user_id', $user->id)
            ->whereNull('personal_expense_group_id')
            ->where(fn ($sub) => $sub->whereNull('is_archived')->orWhere('is_archived', false))
            ->with('category');

        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->whereLike('description', "%{$q}%")
                    ->orWhereLike('amount', "%{$q}%")
                    ->orWhereLike('done_by', "%{$q}%")
                    ->orWhereLike('done_to', "%{$q}%")
                    ->orWhereLike('payment_method', "%{$q}%")
                    ->orWhereHas('category', fn ($c) => $c->whereLike('name', "%{$q}%")->orWhereHas('parent', fn ($p) => $p->whereLike('name', "%{$q}%")));
            });
        }

        $expenses = $query->orderByDesc('date')->orderByDesc('id')->take(60)->get();

        return response()->json($expenses->map(fn ($exp) => [
            'id' => $exp->id,
            'description' => $exp->description ?: ($exp->category?->name ?? 'Personal Expense'),
            'amount' => number_format($exp->totalAmount(), 2),
            'raw_amount' => $exp->totalAmount(),
            'date' => $exp->date->format('d M Y'),
            'category' => $exp->category?->name ?? 'Personal',
            'done_by' => $exp->done_by ?: 'Me',
            'done_to' => $exp->done_to ?? '',
            'payment_method' => $exp->payment_method ?: 'Cash',
        ]));
    }

    public function attachExpenses(Request $request, PersonalExpenseGroup $personalExpenseGroup): RedirectResponse
    {
        abort_if($personalExpenseGroup->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'expense_ids' => 'required|array|min:1',
            'expense_ids.*' => 'integer|exists:personal_expenses,id',
        ]);

        $expenses = PersonalExpense::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $validated['expense_ids'])
            ->get();

        DB::transaction(function () use ($personalExpenseGroup, $expenses): void {
            $expenses->each->update(['personal_expense_group_id' => $personalExpenseGroup->id]);
        });

        return back()->with('success', count($expenses).' personal expense(s) added to group "'.$personalExpenseGroup->name.'".');
    }

    public function ungroup(Request $request, PersonalExpenseGroup $personalExpenseGroup): RedirectResponse
    {
        abort_if($personalExpenseGroup->user_id !== $request->user()->id, 403);

        DB::transaction(function () use ($personalExpenseGroup): void {
            $personalExpenseGroup->personalExpenses()->update(['personal_expense_group_id' => null]);
            $personalExpenseGroup->delete();
        });

        return back()->with('success', 'Personal expense group removed. The individual expense rows were kept.');
    }

    public function renameGroup(Request $request, PersonalExpenseGroup $personalExpenseGroup): RedirectResponse
    {
        abort_if($personalExpenseGroup->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $personalExpenseGroup->update(['name' => $validated['name']]);

        return back()->with('success', 'Personal expense group name updated.');
    }

    public function detachFromGroup(Request $request, PersonalExpenseGroup $personalExpenseGroup, PersonalExpense $personalExpense, ExpenseGroupingService $grouping): RedirectResponse
    {
        if ($personalExpenseGroup->user_id !== $request->user()->id
            || $personalExpense->user_id !== $request->user()->id
            || $personalExpense->personal_expense_group_id !== $personalExpenseGroup->id) {
            abort(403);
        }

        $personalExpense->update(['personal_expense_group_id' => null]);

        if ($grouping->dissolveIfTooSmall($personalExpenseGroup)) {
            return back()->with('success', 'Expense detached from group. Group dissolved as fewer than 2 items remain.');
        }

        return back()->with('success', 'Expense detached from group.');
    }

    public function archive(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        abort_if($personalExpense->user_id !== $request->user()->id, 403);

        app(ExpenseDeletionService::class)->archive($personalExpense);

        return back()->with('success', 'Personal expense moved to Archived/Historical.');
    }

    public function restore(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        abort_if($personalExpense->user_id !== $request->user()->id, 403);

        app(ExpenseDeletionService::class)->restore($personalExpense);

        return back()->with('success', 'Personal expense restored to Active.');
    }

    /**
     * Mark a personal expense as settled and closed.
     */
    public function close(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        abort_if($personalExpense->user_id !== $request->user()->id, 403);

        $personalExpense->markClosed();

        return back()->with('success', 'Personal expense marked as settled.');
    }

    public function reopen(Request $request, PersonalExpense $personalExpense): RedirectResponse
    {
        abort_if($personalExpense->user_id !== $request->user()->id, 403);

        $personalExpense->reopen();

        return back()->with('success', 'Personal expense reopened.');
    }

    public function convertToNormal(PersonalExpense $personalExpense): RedirectResponse
    {
        abort_if($personalExpense->user_id !== auth()->id(), 403);

        if ($personalExpense->syncLinkedNormalExpense() === null) {
            return back()->with('error', 'You paid nothing on this bill, so there is no normal expense to record.');
        }

        return back()->with('success', 'Personal expense recorded as a normal expense successfully!');
    }

    public function destroy(Request $request, PersonalExpense $personalExpense, ExpenseDeletionService $deletion, CreditDebtUnlinkService $unlinkService): RedirectResponse
    {
        abort_if($personalExpense->user_id !== auth()->id(), 403);

        if ($request->input('action') === 'archive') {
            return $this->archive($request, $personalExpense);
        }

        $block = $deletion->blockReason($personalExpense);
        if ($block) {
            return back()->with('error', $block['message']);
        }

        $permanent = $deletion->isPermanent($personalExpense, $request->boolean('permanent') || $request->input('action') === 'delete_permanent');

        $choice = $unlinkService->deleteChoiceFor($personalExpense, $request, route('personal-expenses.destroy', $personalExpense), $request->only(['permanent', 'action']));
        if ($choice) {
            return back()->with('link_choice', $choice);
        }

        DB::transaction(fn () => $deletion->dissolveSmallGroups(
            $deletion->delete($personalExpense, $request->input(CreditDebtUnlinkService::FIELD), $permanent)
        ));

        if ($permanent) {
            return back()->with('success', 'Personal expense permanently deleted.');
        }

        return redirect()->route('personal-expenses.index')->with('success', 'Personal expense moved to Historical records.');
    }

    /**
     * Cost of the matching personal expenses less their refunds and money paid back.
     *
     * @param  Builder<PersonalExpense>  $query
     */
    private function netSum(Builder $query): float
    {
        $cost = (float) (clone $query)->sum(DB::raw('amount + gst_amount'));
        $back = (float) MoneyBack::query()
            ->whereIn('personal_expense_id', (clone $query)->reorder()->select('personal_expenses.id'))
            ->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)
            ->sum('amount');

        return round($cost - $back, 2);
    }

    /**
     * netSum() for each category ('' = no category).
     *
     * @param  Builder<PersonalExpense>  $query
     * @return array<int|string, float>
     */
    private function netByCategory(Builder $query): array
    {
        $costs = (clone $query)->toBase()->selectRaw('category_id, SUM(amount + gst_amount) as total')->groupBy('category_id')->pluck('total', 'category_id')->all();
        $backs = MoneyBack::query()
            ->whereIn('personal_expense_id', (clone $query)->reorder()->select('personal_expenses.id'))
            ->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)
            ->with('personalExpense:id,category_id')
            ->get()
            ->groupBy(fn (MoneyBack $back) => $back->personalExpense?->category_id)
            ->map(fn ($items): float => (float) $items->sum('amount'));

        return collect($costs)->map(fn ($total, $id): float => round((float) $total - (float) $backs->get($id, 0), 2))->all();
    }

    /**
     * "Pay with more than one method": the lines as given (amount, method, change back), turned into
     * what each method really paid. Null when the row is off. They must add up to the bill.
     *
     * @return Collection<int, array{payment_method: string, amount: float, change_received: ?float}>|null
     */
    private function paymentLinesFrom(Request $request, float $bill): ?Collection
    {
        if (! $request->boolean('add_group_expense')) {
            return null;
        }

        $lines = collect($request->input('group_expenses', []))
            ->filter(fn ($line): bool => is_array($line) && (filled($line['amount'] ?? null) || filled($line['change'] ?? null)))
            ->values();
        $request->merge(['group_expenses' => $lines->all()]);

        $request->validate([
            'group_expenses' => ['required', 'array', 'min:2'],
            'group_expenses.*.amount' => ['required', 'numeric', 'min:0.01'],
            'group_expenses.*.payment_method' => ['required', 'string', 'max:50', 'distinct', 'not_in:Split'],
            'group_expenses.*.change' => ['nullable', 'numeric', 'min:0'],
        ], [
            'group_expenses.required' => 'Add at least two payment lines, or turn off "Pay with more than one method".',
            'group_expenses.min' => 'Add at least two payment lines, or turn off "Pay with more than one method".',
            'group_expenses.*.amount.required' => 'Enter an amount on every payment line.',
            'group_expenses.*.payment_method.distinct' => 'Use each payment method only once.',
        ]);

        $lines = $lines->map(function (array $line, int $index): array {
            $given = round((float) $line['amount'], 2);
            $change = round((float) ($line['change'] ?? 0), 2);

            if ($change > 0 && $change >= $given) {
                throw ValidationException::withMessages(["group_expenses.{$index}.change" => 'Change back must be less than the amount given on that line.']);
            }

            return ['payment_method' => (string) $line['payment_method'], 'amount' => round($given - $change, 2), 'change_received' => $change > 0 ? $change : null];
        });

        if ($lines->filter(fn (array $line): bool => $line['change_received'] !== null)->count() > 1) {
            throw ValidationException::withMessages(['group_expenses' => 'Change back can be on one payment line only.']);
        }

        if (abs((float) $lines->sum('amount') - $bill) > 0.05) {
            throw ValidationException::withMessages(['group_expenses' => 'The payment lines must add up to the bill (₹'.number_format($bill, 2).').']);
        }

        return $lines;
    }

    /**
     * Payment method and change for the record: one method as chosen, or "UPI + Cash" with the
     * change of the line it came back on.
     *
     * @param  array<string, mixed>  $validated
     * @param  Collection<int, array{payment_method: string, amount: float, change_received: ?float}>|null  $lines
     * @return array{payment_method: string, change_received: ?float, change_method: ?string}
     */
    private static function paymentFields(array $validated, ?Collection $lines): array
    {
        if ($lines === null) {
            return ['payment_method' => $validated['payment_method'] ?? 'Cash', ...self::changeFields($validated)];
        }

        $withChange = $lines->first(fn (array $line): bool => $line['change_received'] !== null);

        return [
            'payment_method' => $lines->pluck('payment_method')->implode(' + '),
            'change_received' => $withChange['change_received'] ?? null,
            'change_method' => $withChange['payment_method'] ?? null,
        ];
    }

    /**
     * @param  Collection<int, array{payment_method: string, amount: float, change_received: ?float}>  $lines
     */
    private function savePaymentLines(PersonalExpense $personalExpense, Collection $lines): void
    {
        $personalExpense->paymentLines()->delete();
        $lines->values()->each(fn (array $line, int $position) => $personalExpense->paymentLines()->create([...$line, 'position' => $position]));
        $personalExpense->load('paymentLines');
    }

    /**
     * Change handed back on the payment (Phase 2.5b); the method is kept only when it differs.
     *
     * @param  array<string, mixed>  $validated
     * @return array{change_received: ?float, change_method: ?string}
     */
    private static function changeFields(array $validated): array
    {
        $change = round((float) ($validated['change_received'] ?? 0), 2);
        $paidWith = $validated['payment_method'] ?? 'Cash';
        $method = $validated['change_method'] ?? null;

        return [
            'change_received' => $change > 0 ? $change : null,
            'change_method' => $change > 0 && filled($method) && $method !== $paidWith ? $method : null,
        ];
    }
}
