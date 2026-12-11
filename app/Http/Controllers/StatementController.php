<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\MoneyBack;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Setting;
use App\Models\User;
use App\Services\CategoryTreeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StatementController extends Controller
{
    /**
     * Printed lines that fit on one A4 page. A plain row uses 2 lines; long descriptions,
     * notes and "paid by" lines add more, so a page holds fewer tall rows.
     */
    private const PRINT_LINES_PER_PAGE = 46;

    /** The first page also carries the header and summary cards. */
    private const PRINT_LINES_FIRST_PAGE = 22;

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $request->get('tab', 'normal');

        $normalStatements = ExpenseStatement::query()
            ->where('user_id', $user->id)
            ->where('type', 'normal')
            ->latest()
            ->get();

        $personalStatements = ExpenseStatement::query()
            ->where('user_id', $user->id)
            ->where('type', 'personal')
            ->latest()
            ->get();

        $normalCategories = ExpenseCategory::query()
            ->with('parent')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->withCount(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')])
            ->withSum(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')], 'amount')
            ->orderBy('name')
            ->get();

        $personalCategories = PersonalExpenseCategory::query()
            ->with('parent')
            ->where('is_archived', false)
            ->withCount(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)])
            ->withSum(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)], 'amount')
            ->orderBy('name')
            ->get();
        $normalCategories = ExpenseCategory::inTreeOrder($normalCategories);
        $personalCategories = PersonalExpenseCategory::inTreeOrder($personalCategories);

        // Sample expenses for custom picker dialogs
        $recentNormalExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->with(['category.parent', 'moneyBacks'])
            ->latest('date')
            ->take(100)
            ->get();

        $recentPersonalExpenses = PersonalExpense::query()
            ->where('user_id', $user->id)
            ->where('is_voluntary', false)
            ->with(['category.parent', 'moneyBacks'])
            ->latest('date')
            ->take(100)
            ->get();

        $allowStatementDeletion = (bool) Setting::getVal('allow_statement_deletion', true);

        return view('finance.statements.index', compact(
            'tab',
            'normalStatements',
            'personalStatements',
            'normalCategories',
            'personalCategories',
            'recentNormalExpenses',
            'recentPersonalExpenses',
            'allowStatementDeletion'
        ));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $type = $request->get('type', 'normal');

        $normalCategories = ExpenseCategory::query()
            ->with('parent')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->withCount(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')])
            ->withSum(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')], 'amount')
            ->orderBy('name')
            ->get();

        $personalCategories = PersonalExpenseCategory::query()
            ->with('parent')
            ->where('is_archived', false)
            ->withCount(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)])
            ->withSum(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)], 'amount')
            ->orderBy('name')
            ->get();
        $normalCategories = ExpenseCategory::inTreeOrder($normalCategories);
        $personalCategories = PersonalExpenseCategory::inTreeOrder($personalCategories);

        $recentNormalExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->with(['category.parent', 'moneyBacks'])
            ->latest('date')
            ->take(100)
            ->get();

        $recentPersonalExpenses = PersonalExpense::query()
            ->where('user_id', $user->id)
            ->where('is_voluntary', false)
            ->with(['category.parent', 'moneyBacks'])
            ->latest('date')
            ->take(100)
            ->get();

        return view('finance.statements.create', compact(
            'type',
            'normalCategories',
            'personalCategories',
            'recentNormalExpenses',
            'recentPersonalExpenses'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'type' => 'required|in:normal,personal',
            'period_type' => 'required|in:all,day,week,month,previous_month,year,custom',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer',
            'custom_expense_ids' => 'nullable|array',
            'custom_expense_ids.*' => 'integer',
            'notes' => 'nullable|string',
        ]);

        [$startDate, $endDate] = $this->resolveDates($validated['period_type'], $validated['start_date'] ?? null, $validated['end_date'] ?? null);

        $totalAmount = 0.0;
        $type = $validated['type'];
        $customExpenseIds = null;

        if (! empty($validated['custom_expense_ids'])) {
            if ($type === 'normal') {
                $query = Expense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', array_map('intval', $validated['custom_expense_ids']))
                    ->whereNull('parent_id')
                    ->where('is_voluntary', false);
                $customExpenseIds = $query->pluck('id')->map('intval')->all();
                $totalAmount = (float) $this->countedNetSum(clone $query, $type);
            } else {
                $query = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', array_map('intval', $validated['custom_expense_ids']))
                    ->where('is_voluntary', false);
                $customExpenseIds = $query->pluck('id')->map('intval')->all();
                $totalAmount = (float) $this->countedNetSum(clone $query, $type);
            }
        } else {
            if ($type === 'normal') {
                $q = Expense::query()
                    ->where('user_id', $user->id)
                    ->whereNull('parent_id')
                    ->where('is_voluntary', false);
                if ($startDate && $endDate) {
                    $q->whereBetween('date', [$startDate, $endDate]);
                }
                if (! empty($validated['category_ids'])) {
                    $q->whereIn('category_id', ExpenseCategory::idsWithSubcategories($validated['category_ids']));
                }
                $customExpenseIds = $q->pluck('id')->map('intval')->toArray();
                $totalAmount = (float) $this->countedNetSum(clone $q, $type);
            } else {
                $q = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->where('is_voluntary', false);
                if ($startDate && $endDate) {
                    $q->whereBetween('date', [$startDate, $endDate]);
                }
                if (! empty($validated['category_ids'])) {
                    $q->whereIn('category_id', PersonalExpenseCategory::idsWithSubcategories($validated['category_ids']));
                }
                $customExpenseIds = $q->pluck('id')->map('intval')->toArray();
                $totalAmount = (float) $this->countedNetSum(clone $q, $type);
            }
        }

        $count = ExpenseStatement::where('user_id', $user->id)->where('type', $type)->count() + 1;
        $title = ! empty($validated['title'])
            ? $validated['title']
            : ucfirst($type).' Expense Statement #'.$count.' ('.now()->format('M Y').')';

        $statement = ExpenseStatement::create([
            'user_id' => $user->id,
            'title' => $title,
            'type' => $type,
            'period_type' => $validated['period_type'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'category_ids' => $validated['category_ids'] ?? null,
            'custom_expense_ids' => $customExpenseIds,
            'total_amount' => $totalAmount,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('statements.show', $statement)->with('success', 'Statement created successfully!');
    }

    public function show(Request $request, ExpenseStatement $statement): View
    {
        abort_if($statement->user_id !== auth()->id(), 403);

        $items = $this->statementItems($statement, $request->user());
        $excludedItems = $this->itemsByIds($statement, $request->user(), $statement->excluded_expense_ids ?? []);

        // Closed (settled) items stay listed but are not counted, as on the Expenses page.
        $countedItems = $items->reject(fn ($item): bool => $statement->notCountedReason($item) !== null);
        $itemsTotal = round($countedItems->sum(fn ($item) => $item->netAmount()), 2);
        $closedItems = $items->filter(fn ($item): bool => $statement->notCountedReason($item) !== null);
        $closedTotal = round($closedItems->sum(fn ($item) => $item->netAmount()), 2);

        // Category breakdown, largest first, with each category's share of the total
        $categoryBreakdown = app(CategoryTreeService::class)->breakdown($countedItems, $itemsTotal, fn ($item): float => $item->netAmount());

        // Personal expense Done By & Done To breakdown
        $doneByBreakdown = collect();
        if ($statement->isPersonal()) {
            $doneByBreakdown = $countedItems->groupBy(fn ($item) => $item->done_by ?: 'Me')
                ->map(function ($group) {
                    $doneToList = $group->pluck('done_to')->filter()->unique()->values();

                    return [
                        'count' => $group->count(),
                        'total' => round($group->sum(fn ($i) => $i->netAmount()), 2),
                        'done_to' => $doneToList->isNotEmpty() ? $doneToList->implode(', ') : 'Self',
                    ];
                });
        }

        $allowStatementDeletion = (bool) Setting::getVal('allow_statement_deletion', true);

        $printPages = $this->printPages($items, $statement);
        $monthTotals = collect($printPages)->pluck('month_total')->filter()->values();
        $closedCount = $closedItems->count();
        $savedTotal = (float) $statement->total_amount;
        $savedTotalDiffers = abs($itemsTotal - $savedTotal) >= 0.01 && abs($itemsTotal + $closedTotal - $savedTotal) >= 0.01;

        return view('finance.statements.show', compact('statement', 'items', 'categoryBreakdown', 'allowStatementDeletion', 'doneByBreakdown', 'printPages', 'monthTotals', 'itemsTotal', 'closedCount', 'closedTotal', 'savedTotalDiffers', 'excludedItems'));
    }

    /**
     * Narrow a statement query to the items its total counts (see ExpenseStatement::notCountedReason).
     *
     * @param  Builder<Expense>|Builder<PersonalExpense>  $query
     * @return Builder<Expense>|Builder<PersonalExpense>
     */
    /**
     * Counted cost less refunds and money paid back (Phase 2.5b): a statement totals net cost.
     */
    private function countedNetSum(Builder $query, string $type): float
    {
        $counted = $this->countedQuery($query, $type);
        $cost = (float) (clone $counted)->sum(DB::raw('amount + gst_amount'));
        $back = (float) MoneyBack::query()
            ->whereIn($type === 'normal' ? 'expense_id' : 'personal_expense_id', (clone $counted)->reorder()->select($counted->getModel()->getTable().'.id'))
            ->where('kind', '!=', MoneyBack::KIND_GIVEN_BACK)
            ->sum('amount');

        return round($cost - $back, 2);
    }

    private function countedQuery(Builder $query, string $type): Builder
    {
        $query->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
        if ($type === 'normal') {
            $query->where('is_closed', false);
        }

        return $query;
    }

    /**
     * The statement's current line items: its saved list of ids, or (older statements
     * without a list) everything in its period and categories taken before it was made.
     *
     * @return Collection<int, Expense|PersonalExpense>
     */
    private function statementItems(ExpenseStatement $statement, User $user): Collection
    {
        $items = collect();

        if (is_array($statement->custom_expense_ids)) {
            $ids = array_map('intval', $statement->custom_expense_ids);
            if ($statement->isNormal()) {
                $items = Expense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', $ids)
                    ->where('is_voluntary', false)
                    ->with(['category.parent', 'paidByFriend', 'friendSplit.friend', 'friendSplits.friend', 'moneyBacks'])
                    ->orderByDesc('date')
                    ->get();
            } else {
                $items = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', $ids)
                    ->where('is_voluntary', false)
                    ->with(['category.parent', 'moneyBacks'])
                    ->orderByDesc('date')
                    ->get();
            }
        } else {
            if ($statement->isNormal()) {
                $q = Expense::query()
                    ->where('user_id', $user->id)
                    ->whereNull('parent_id')
                    ->where('is_voluntary', false)
                    ->where('created_at', '<=', $statement->created_at)
                    ->with(['category.parent', 'paidByFriend', 'friendSplit.friend', 'friendSplits.friend', 'moneyBacks']);
                if ($statement->start_date && $statement->end_date) {
                    $q->whereBetween('date', [$statement->start_date->toDateString(), $statement->end_date->toDateString()]);
                }
                if (! empty($statement->category_ids)) {
                    $q->whereIn('category_id', $statement->category_ids);
                }
                $items = $q->orderByDesc('date')->get();
            } else {
                $q = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->where('is_voluntary', false)
                    ->where('created_at', '<=', $statement->created_at)
                    ->with(['category.parent', 'moneyBacks']);
                if ($statement->start_date && $statement->end_date) {
                    $q->whereBetween('date', [$statement->start_date->toDateString(), $statement->end_date->toDateString()]);
                }
                if (! empty($statement->category_ids)) {
                    $q->whereIn('category_id', $statement->category_ids);
                }
                $items = $q->orderByDesc('date')->get();
            }
        }

        return $items;
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return Collection<int, Expense|PersonalExpense>
     */
    private function itemsByIds(ExpenseStatement $statement, User $user, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $query = $statement->isNormal()
            ? Expense::query()->with(['category.parent', 'paidByFriend', 'friendSplit.friend', 'friendSplits.friend', 'moneyBacks'])
            : PersonalExpense::query()->with(['category.parent', 'moneyBacks']);

        return $query->where('user_id', $user->id)
            ->whereIn('id', array_map('intval', $ids))
            ->orderByDesc('date')
            ->get();
    }

    /**
     * Leave chosen items out of a saved statement, or put left-out items back.
     * Left-out ids are kept, so nothing is lost; the saved total is recalculated.
     */
    public function updateItems(Request $request, ExpenseStatement $statement): RedirectResponse
    {
        abort_if($statement->user_id !== auth()->id(), 403);

        $validated = $request->validate([
            'leave_out' => 'nullable|array',
            'leave_out.*' => 'integer',
            'put_back' => 'nullable|array',
            'put_back.*' => 'integer',
        ]);

        $user = $request->user();
        $currentIds = $this->statementItems($statement, $user)->pluck('id')->map('intval')->all();
        $excludedIds = array_map('intval', $statement->excluded_expense_ids ?? []);
        $leaveOut = array_values(array_intersect(array_map('intval', $validated['leave_out'] ?? []), $currentIds));
        $putBack = array_values(array_intersect(array_map('intval', $validated['put_back'] ?? []), $excludedIds));

        $includedIds = array_values(array_unique(array_merge(array_diff($currentIds, $leaveOut), $putBack)));
        $excludedIds = array_values(array_unique(array_merge(array_diff($excludedIds, $putBack), $leaveOut)));

        $statement->custom_expense_ids = $includedIds;
        $statement->excluded_expense_ids = $excludedIds === [] ? null : $excludedIds;
        $statement->total_amount = round($this->itemsByIds($statement, $user, $includedIds)
            ->reject(fn ($item): bool => $statement->notCountedReason($item) !== null)
            ->sum(fn ($item) => $item->netAmount()), 2);
        $statement->save();

        $message = collect([
            $leaveOut !== [] ? count($leaveOut).' left out' : null,
            $putBack !== [] ? count($putBack).' put back' : null,
        ])->filter()->implode(', ');

        return back()->with('success', $message !== '' ? "Statement items updated: {$message}." : 'No items changed.');
    }

    /**
     * Line items split for printing: each month starts a new page, and a page ends when its
     * rows would no longer fit on paper (see PRINT_LINES_PER_PAGE). Every page and month has
     * its own total; closed items are listed but not counted.
     *
     * @return array<int, array{month: string, items: Collection<int, Expense|PersonalExpense>, first_number: int, page_total: float, page_count: int, month_total: array{label: string, count: int, total: float, closed_count: int, closed_total: float, is_partial: bool, is_single_page: bool}|null}>
     */
    private function printPages(Collection $items, ExpenseStatement $statement): array
    {
        $itemDate = fn ($item): Carbon => Carbon::parse($statement->isNormal() ? $item->date : ($item->date ?? $item->created_at));
        $periodEnd = $statement->end_date ? Carbon::parse($statement->end_date) : null;
        $counted = fn (Collection $group): Collection => $group->reject(fn ($item): bool => $statement->notCountedReason($item) !== null);

        $pages = [];
        $number = 1;
        foreach ($items->groupBy(fn ($item): string => $itemDate($item)->format('Y-m')) as $monthItems) {
            $monthStart = $itemDate($monthItems->first())->startOfMonth();
            $isPartial = $periodEnd !== null && $periodEnd->isSameMonth($monthStart) && $periodEnd->day < $periodEnd->daysInMonth;
            $label = $monthStart->format('F Y').($isPartial ? ' (till '.$periodEnd->format('d M').')' : '');

            $chunks = [];
            $chunk = collect();
            $lines = 0;
            foreach ($monthItems->values() as $item) {
                $budget = $pages === [] && $chunks === [] ? self::PRINT_LINES_FIRST_PAGE : self::PRINT_LINES_PER_PAGE;
                $weight = $this->printLines($item, $statement);
                if ($chunk->isNotEmpty() && $lines + $weight > $budget) {
                    $chunks[] = $chunk;
                    $chunk = collect();
                    $lines = 0;
                }
                $chunk->push($item);
                $lines += $weight;
            }
            $chunks[] = $chunk;

            $monthCounted = $counted($monthItems);
            $monthClosed = $monthItems->filter(fn ($item): bool => $statement->notCountedReason($item) !== null);
            foreach ($chunks as $index => $pageItems) {
                $pageCounted = $counted($pageItems);
                $pages[] = [
                    'month' => $label,
                    'items' => $pageItems,
                    'first_number' => $number,
                    'page_total' => round($pageCounted->sum(fn ($item) => $item->netAmount()), 2),
                    'page_count' => $pageCounted->count(),
                    'month_total' => $index === count($chunks) - 1 ? [
                        'label' => $label,
                        'count' => $monthCounted->count(),
                        'total' => round($monthCounted->sum(fn ($item) => $item->netAmount()), 2),
                        'closed_count' => $monthClosed->count(),
                        'closed_total' => round($monthClosed->sum(fn ($item) => $item->netAmount()), 2),
                        'is_partial' => $isPartial,
                        'is_single_page' => count($chunks) === 1,
                    ] : null,
                ];
                $number += $pageItems->count();
            }
        }

        return $pages;
    }

    /**
     * Estimated printed height of one row, in lines: 2 for the row itself, plus wrapped
     * description and note lines, the "Done by" line and any "paid via" lines.
     */
    private function printLines(Expense|PersonalExpense $item, ExpenseStatement $statement): int
    {
        $description = (string) ($item->description ?: ($item->title ?? ''));
        $lines = 2 + max(0, (int) ceil(mb_strlen($description) / 55) - 1);
        if (filled($item->notes)) {
            $lines += (int) ceil(mb_strlen((string) $item->notes) / 80);
        }
        if ($statement->isPersonal()) {
            $lines++;
        }
        if ($item->moneyBackTotal() > 0) {
            $lines++;
        }
        if ($statement->isNormal() && $item->relationLoaded('friendSplits')) {
            $lines += $item->friendSplits->filter(fn ($split): bool => (float) $split->paid_by_friend_amount > 0 && filled($split->payment_method))->count();
        }

        return $lines;
    }

    public function update(Request $request, ExpenseStatement $statement): RedirectResponse
    {
        abort_if($statement->user_id !== auth()->id(), 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $statement->update($validated);

        return back()->with('success', 'Statement updated successfully.');
    }

    public function destroy(ExpenseStatement $statement): RedirectResponse
    {
        abort_if($statement->user_id !== auth()->id(), 403);
        abort_if(! (bool) Setting::getVal('allow_statement_deletion', true), 403, 'Statement deletion is disabled in Settings.');

        $type = $statement->type;
        $statement->delete();

        return redirect()->route('statements.index', ['tab' => $type])->with('success', 'Statement deleted.');
    }

    private function resolveDates(string $periodType, ?string $start, ?string $end): array
    {
        $today = Carbon::today();

        if ($periodType === 'month' && $start) {
            $m = Carbon::parse(strlen($start) === 7 ? $start.'-01' : $start);

            return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        }

        return match ($periodType) {
            'day' => [$today->toDateString(), $today->toDateString()],
            'week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            'previous_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'custom' => [
                $start ?: $today->copy()->startOfMonth()->toDateString(),
                $end ?: $today->toDateString(),
            ],
            default => [null, null],
        };
    }
}
