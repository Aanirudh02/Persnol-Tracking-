<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StatementController extends Controller
{
    /** Line items per printed page; a month with more items continues on the next page. */
    private const ROWS_PER_PRINTED_PAGE = 15;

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
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->withCount(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')])
            ->withSum(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')], 'amount')
            ->orderBy('name')
            ->get();

        $personalCategories = PersonalExpenseCategory::query()
            ->where('is_archived', false)
            ->withCount(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)])
            ->withSum(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)], 'amount')
            ->orderBy('name')
            ->get();

        // Sample expenses for custom picker dialogs
        $recentNormalExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->with('category')
            ->latest('date')
            ->take(100)
            ->get();

        $recentPersonalExpenses = PersonalExpense::query()
            ->where('user_id', $user->id)
            ->where('is_voluntary', false)
            ->with('category')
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
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->withCount(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')])
            ->withSum(['expenses' => fn ($q) => $q->where('user_id', $user->id)->whereNull('parent_id')], 'amount')
            ->orderBy('name')
            ->get();

        $personalCategories = PersonalExpenseCategory::query()
            ->where('is_archived', false)
            ->withCount(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)])
            ->withSum(['personalExpenses' => fn ($q) => $q->where('user_id', $user->id)], 'amount')
            ->orderBy('name')
            ->get();

        $recentNormalExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_voluntary', false)
            ->with('category')
            ->latest('date')
            ->take(100)
            ->get();

        $recentPersonalExpenses = PersonalExpense::query()
            ->where('user_id', $user->id)
            ->where('is_voluntary', false)
            ->with('category')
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
                $totalAmount = (float) $query->sum(DB::raw('amount + gst_amount'));
            } else {
                $query = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', array_map('intval', $validated['custom_expense_ids']))
                    ->where('is_voluntary', false);
                $customExpenseIds = $query->pluck('id')->map('intval')->all();
                $totalAmount = (float) $query->sum(DB::raw('amount + gst_amount'));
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
                    $q->whereIn('category_id', $validated['category_ids']);
                }
                $customExpenseIds = $q->pluck('id')->map('intval')->toArray();
                $totalAmount = (float) $q->sum(DB::raw('amount + gst_amount'));
            } else {
                $q = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->where('is_voluntary', false);
                if ($startDate && $endDate) {
                    $q->whereBetween('date', [$startDate, $endDate]);
                }
                if (! empty($validated['category_ids'])) {
                    $q->whereIn('category_id', $validated['category_ids']);
                }
                $customExpenseIds = $q->pluck('id')->map('intval')->toArray();
                $totalAmount = (float) $q->sum(DB::raw('amount + gst_amount'));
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

        $items = collect();
        $user = $request->user();

        if (is_array($statement->custom_expense_ids)) {
            $ids = array_map('intval', $statement->custom_expense_ids);
            if ($statement->isNormal()) {
                $items = Expense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', $ids)
                    ->where('is_voluntary', false)
                    ->with(['category', 'paidByFriend', 'friendSplit.friend', 'friendSplits.friend'])
                    ->orderByDesc('date')
                    ->get();
            } else {
                $items = PersonalExpense::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', $ids)
                    ->where('is_voluntary', false)
                    ->with('category')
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
                    ->with(['category', 'paidByFriend', 'friendSplit.friend', 'friendSplits.friend']);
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
                    ->with('category');
                if ($statement->start_date && $statement->end_date) {
                    $q->whereBetween('date', [$statement->start_date->toDateString(), $statement->end_date->toDateString()]);
                }
                if (! empty($statement->category_ids)) {
                    $q->whereIn('category_id', $statement->category_ids);
                }
                $items = $q->orderByDesc('date')->get();
            }
        }

        // Category breakdown calculation
        $categoryBreakdown = $items->groupBy(fn ($item) => $item->category?->name ?? 'Uncategorized')
            ->map(function ($group) {
                $sum = $group->sum(fn ($i) => $i->totalAmount());

                return [
                    'count' => $group->count(),
                    'total' => round($sum, 2),
                ];
            });

        // Personal expense Done By & Done To breakdown
        $doneByBreakdown = collect();
        if ($statement->isPersonal()) {
            $doneByBreakdown = $items->groupBy(fn ($item) => $item->done_by ?: 'Me')
                ->map(function ($group) {
                    $doneToList = $group->pluck('done_to')->filter()->unique()->values();

                    return [
                        'count' => $group->count(),
                        'total' => round($group->sum(fn ($i) => $i->totalAmount()), 2),
                        'done_to' => $doneToList->isNotEmpty() ? $doneToList->implode(', ') : 'Self',
                    ];
                });
        }

        $allowStatementDeletion = (bool) Setting::getVal('allow_statement_deletion', true);

        $printPages = $this->printPages($items, $statement);
        $monthTotals = collect($printPages)->pluck('month_total')->filter()->values();
        $itemsTotal = round($items->sum(fn ($item) => $item->totalAmount()), 2);

        return view('finance.statements.show', compact('statement', 'items', 'categoryBreakdown', 'allowStatementDeletion', 'doneByBreakdown', 'printPages', 'monthTotals', 'itemsTotal'));
    }

    /**
     * Line items split for printing: each month starts a new page, a month with more than
     * ROWS_PER_PRINTED_PAGE items continues on the next page, and every page and month has its own total.
     *
     * @return array<int, array{month: string, items: Collection<int, Expense|PersonalExpense>, first_number: int, page_total: float, month_total: array{label: string, count: int, total: float, is_partial: bool, is_single_page: bool}|null}>
     */
    private function printPages(Collection $items, ExpenseStatement $statement): array
    {
        $itemDate = fn ($item): Carbon => Carbon::parse($statement->isNormal() ? $item->date : ($item->date ?? $item->created_at));
        $periodEnd = $statement->end_date ? Carbon::parse($statement->end_date) : null;

        $pages = [];
        $number = 1;
        foreach ($items->groupBy(fn ($item): string => $itemDate($item)->format('Y-m')) as $monthItems) {
            $monthStart = $itemDate($monthItems->first())->startOfMonth();
            $isPartial = $periodEnd !== null && $periodEnd->isSameMonth($monthStart) && $periodEnd->day < $periodEnd->daysInMonth;
            $label = $monthStart->format('F Y').($isPartial ? ' (till '.$periodEnd->format('d M').')' : '');
            $chunks = $monthItems->values()->chunk(self::ROWS_PER_PRINTED_PAGE);

            foreach ($chunks as $index => $chunk) {
                $pages[] = [
                    'month' => $label,
                    'items' => $chunk->values(),
                    'first_number' => $number,
                    'page_total' => round($chunk->sum(fn ($item) => $item->totalAmount()), 2),
                    'month_total' => $index === $chunks->keys()->last() ? [
                        'label' => $label,
                        'count' => $monthItems->count(),
                        'total' => round($monthItems->sum(fn ($item) => $item->totalAmount()), 2),
                        'is_partial' => $isPartial,
                        'is_single_page' => $chunks->count() === 1,
                    ] : null,
                ];
                $number += $chunk->count();
            }
        }

        return $pages;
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
