<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Services\ExpenseClassificationService;
use App\Services\OptionsService;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseClassificationController extends Controller
{
    public function index(Request $request, OptionsService $options, ExpenseClassificationService $tags): View
    {
        $user = $request->user();
        $classifications = $options->for('expense_classification', $user->id);

        $domain = $request->get('domain', 'normal');
        $period = $request->get('period', 'all');
        $fromDate = DateFilter::day($request->input('from_date'));
        $toDate = DateFilter::day($request->input('to_date'));
        $categoryId = $request->get('category_id');
        $statusFilter = $request->get('status', 'all');

        [$startDate, $endDate] = $this->resolveDateRange($period, $fromDate, $toDate);

        $expenses = collect();
        $personalExpenses = collect();

        if (in_array($domain, ['normal', 'all'])) {
            $q = Expense::query()
                ->where('user_id', $user->id)
                ->whereNull('parent_id')
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($categoryId) {
                $q->whereIn('category_id', ExpenseCategory::idsWithSubcategories((int) $categoryId));
            }
            if ($statusFilter === 'unclassified') {
                $q->where(fn ($query) => $query->whereNull('classification')->orWhere('classification', ''));
            } elseif ($statusFilter !== 'all') {
                $tags->whereTagged($q, $statusFilter, $user->id);
            }

            $expenses = $q->get();
        }

        if (in_array($domain, ['personal', 'all'])) {
            $q = PersonalExpense::query()
                ->where('user_id', $user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($categoryId) {
                $q->whereIn('category_id', PersonalExpenseCategory::idsWithSubcategories((int) $categoryId));
            }
            if ($statusFilter === 'unclassified') {
                $q->where(fn ($query) => $query->whereNull('classification')->orWhere('classification', ''));
            } elseif ($statusFilter !== 'all') {
                $tags->whereTagged($q, $statusFilter, $user->id);
            }

            $personalExpenses = $q->get();
        }

        $normalCategories = ExpenseCategory::query()->usableBy($user->id)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'parent_id', 'name']);
        $personalCategories = PersonalExpenseCategory::query()->usableBy($user->id)->where('is_archived', false)->orderBy('name')->get(['id', 'parent_id', 'name']);

        $tagOf = fn (?string $tag): ?string => $tags->nameOf($tag, $user->id);

        return view('finance.classification.index', compact(
            'tagOf',
            'classifications',
            'expenses',
            'personalExpenses',
            'domain',
            'period',
            'fromDate',
            'toDate',
            'categoryId',
            'statusFilter',
            'normalCategories',
            'personalCategories',
        ));
    }

    public function save(Request $request, ExpenseClassificationService $tags): RedirectResponse
    {
        $user = $request->user();
        $action = $request->get('action', 'save');
        $names = $tags->names($user->id);
        $items = $request->get('classifications', []);

        foreach (['expense' => Expense::class, 'personal_expense' => PersonalExpense::class] as $kind => $model) {
            $chosen = (array) ($items[$kind] ?? []);
            foreach ($model::query()->where('user_id', $user->id)->whereKey(array_keys($chosen))->get(['id', 'classification']) as $record) {
                $name = $chosen[$record->id] ?: null;
                // An old word for the same tag stays as it was saved
                if (($name === null || in_array($name, $names, true)) && $tags->nameOf($record->classification, $user->id) !== $name) {
                    $model::query()->whereKey($record->id)->update(['classification' => $name ?? '']);
                }
            }
        }

        if ($action === 'save_and_pdf') {
            return redirect()->route('classification.print', array_filter([
                'domain' => $request->get('domain'),
                'period' => $request->get('period'),
                'from_date' => $request->get('from_date'),
                'to_date' => $request->get('to_date'),
                'category_id' => $request->get('category_id'),
            ]))->with('success', 'Classifications saved.');
        }

        return back()->with('success', 'Classifications saved successfully.');
    }

    public function printReport(Request $request, OptionsService $options, ExpenseClassificationService $tags): View
    {
        $user = $request->user();
        $classifications = $options->for('expense_classification', $user->id);

        $domain = $request->get('domain', 'normal');
        $period = $request->get('period', 'month');
        $fromDate = DateFilter::day($request->input('from_date'));
        $toDate = DateFilter::day($request->input('to_date'));
        $categoryId = $request->get('category_id');

        [$startDate, $endDate] = $this->resolveDateRange($period, $fromDate, $toDate);

        $expenses = collect();
        $personalExpenses = collect();

        if (in_array($domain, ['normal', 'all'])) {
            $q = Expense::query()
                ->countedFor($user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($categoryId) {
                $q->whereIn('category_id', ExpenseCategory::idsWithSubcategories((int) $categoryId));
            }

            $expenses = $q->get();
        }

        if (in_array($domain, ['personal', 'all'])) {
            $q = PersonalExpense::query()
                ->countedFor($user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($categoryId) {
                $q->whereIn('category_id', PersonalExpenseCategory::idsWithSubcategories((int) $categoryId));
            }

            $personalExpenses = $q->get();
        }

        // An expense in both lists counts once, under Personal
        $copies = $personalExpenses->pluck('expense_id')->filter()->flip();
        $expenses = $expenses->reject(fn (Expense $expense): bool => $copies->has($expense->id));

        $allItems = $expenses->toBase()->map(fn ($e) => [
            'type' => 'normal',
            'date' => $e->date,
            'description' => $e->description,
            'category' => $e->category?->mainName() ?? '—',
            'payment_method' => $e->payment_method ?? '—',
            'amount' => (float) $e->totalAmount(),
            'classification' => $tags->nameOf($e->classification, $user->id) ?? 'Unclassified',
        ])->merge(
            $personalExpenses->map(fn ($p) => [
                'type' => 'personal',
                'date' => $p->date,
                'description' => $p->description,
                'category' => $p->category?->mainName() ?? '—',
                'payment_method' => $p->payment_method ?? '—',
                'amount' => (float) $p->totalAmount(),
                'classification' => $tags->nameOf($p->classification, $user->id) ?? 'Unclassified',
            ])
        )->sortByDesc('date')->values();

        $byClassification = $allItems->groupBy('classification')->map(fn ($g) => [
            'count' => $g->count(),
            'amount' => $g->sum('amount'),
        ]);

        $byClassificationCategory = $allItems->groupBy(fn ($i) => $i['classification'].'||'.$i['category'])
            ->map(fn ($g, $key) => [
                'classification' => explode('||', $key)[0],
                'category' => explode('||', $key)[1],
                'count' => $g->count(),
                'amount' => $g->sum('amount'),
            ])->values()->sortBy('classification');

        $byClassificationCategoryPayment = $allItems->groupBy(fn ($i) => $i['classification'].'||'.$i['category'].'||'.$i['payment_method'])
            ->map(fn ($g, $key) => [
                'classification' => explode('||', $key)[0],
                'category' => explode('||', $key)[1],
                'payment_method' => explode('||', $key)[2],
                'count' => $g->count(),
                'amount' => $g->sum('amount'),
            ])->values()->sortBy('classification');

        $totalAmount = $allItems->sum('amount');
        $periodLabel = $this->buildPeriodLabel($period, $startDate, $endDate);

        return view('finance.classification.print', compact(
            'allItems',
            'byClassification',
            'byClassificationCategory',
            'byClassificationCategoryPayment',
            'totalAmount',
            'periodLabel',
            'domain',
            'classifications',
        ));
    }

    /** @return array{0: ?string, 1: ?string} */
    private function resolveDateRange(string $period, ?string $fromDate, ?string $toDate): array
    {
        $now = Carbon::now();

        return match ($period) {
            'day' => [$now->toDateString(), $now->toDateString()],
            'week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'year' => [$now->copy()->startOfYear()->toDateString(), $now->copy()->endOfYear()->toDateString()],
            'custom' => [$fromDate, $toDate],
            default => [null, null],
        };
    }

    private function buildPeriodLabel(string $period, ?string $startDate, ?string $endDate): string
    {
        $now = Carbon::now();

        return match ($period) {
            'day' => 'Today – '.$now->format('d M Y'),
            'week' => 'This Week – '.$now->copy()->startOfWeek()->format('d M').' to '.$now->copy()->endOfWeek()->format('d M Y'),
            'month' => 'This Month – '.$now->format('F Y'),
            'year' => 'This Year – '.$now->format('Y'),
            'custom' => ($startDate ? Carbon::parse($startDate)->format('d M Y') : '?').' to '.($endDate ? Carbon::parse($endDate)->format('d M Y') : '?'),
            default => 'All Time',
        };
    }
}
