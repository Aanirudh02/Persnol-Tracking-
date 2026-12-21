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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ExpenseClassificationController extends Controller
{
    /** Rows on one page: a form of more than PHP's max_input_vars (1000) would be cut off without a word */
    private const PER_PAGE = 100;

    public function index(Request $request, OptionsService $options, ExpenseClassificationService $tags): View
    {
        $user = $request->user();
        $classifications = $options->for('expense_classification', $user->id);

        $domain = $request->get('domain', 'normal');
        $period = $request->get('period', 'all');
        $fromDate = DateFilter::day($request->input('from_date'));
        $toDate = DateFilter::day($request->input('to_date'));
        $picked = $this->pickedCategory($request, $domain);
        $categoryId = $picked ? implode('-', $picked) : null;
        $reads = fn (string $book): bool => in_array($domain, [$book, 'all'], true) && ($picked === null || $picked[0] === $book);
        $statusFilter = $request->get('status', 'all');

        [$startDate, $endDate] = $this->resolveDateRange($period, $fromDate, $toDate);

        $expenses = collect();
        $personalExpenses = collect();

        if ($reads('normal')) {
            $q = Expense::query()
                ->where('user_id', $user->id)
                ->whereNull('parent_id')
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($picked) {
                $q->whereIn('category_id', ExpenseCategory::idsWithSubcategories($picked[1]));
            }
            if ($statusFilter === 'unclassified') {
                $q->where(fn ($query) => $query->whereNull('classification')->orWhere('classification', ''));
            } elseif ($statusFilter !== 'all') {
                $tags->whereTagged($q, $statusFilter, $user->id);
            }

            $expenses = $q->get();
        }

        if ($reads('personal')) {
            $q = PersonalExpense::query()
                ->where('user_id', $user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($picked) {
                $q->whereIn('category_id', PersonalExpenseCategory::idsWithSubcategories($picked[1]));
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

        // Both lists as one, newest first, a page at a time
        $all = $expenses->toBase()->map(fn (Expense $expense): array => ['type' => 'expense', 'model' => $expense])
            ->concat($personalExpenses->toBase()->map(fn (PersonalExpense $expense): array => ['type' => 'personal_expense', 'model' => $expense]))
            ->sortByDesc(fn (array $item) => $item['model']->date)
            ->values();
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($all->count() / self::PER_PAGE)));
        $allItems = new LengthAwarePaginator($all->forPage($page, self::PER_PAGE)->values(), $all->count(), self::PER_PAGE, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return view('finance.classification.index', compact(
            'tagOf',
            'classifications',
            'allItems',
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
        $picked = $this->pickedCategory($request, $domain);
        $reads = fn (string $book): bool => in_array($domain, [$book, 'all'], true) && ($picked === null || $picked[0] === $book);

        [$startDate, $endDate] = $this->resolveDateRange($period, $fromDate, $toDate);

        $expenses = collect();
        $personalExpenses = collect();

        if ($reads('normal')) {
            $q = Expense::query()
                ->countedFor($user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($picked) {
                $q->whereIn('category_id', ExpenseCategory::idsWithSubcategories($picked[1]));
            }

            $expenses = $q->get();
        }

        if ($reads('personal')) {
            $q = PersonalExpense::query()
                ->countedFor($user->id)
                ->with(['category'])
                ->orderByDesc('date');

            if ($startDate && $endDate) {
                $q->whereBetween('date', [$startDate, $endDate]);
            }
            if ($picked) {
                $q->whereIn('category_id', PersonalExpenseCategory::idsWithSubcategories($picked[1]));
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
            'amount' => $e->netAmount(),
            'back' => $e->moneyBackTotal(),
            'classification' => $tags->nameOf($e->classification, $user->id) ?? 'Unclassified',
        ])->merge(
            $personalExpenses->map(fn ($p) => [
                'type' => 'personal',
                'date' => $p->date,
                'description' => $p->description,
                'category' => $p->category?->mainName() ?? '—',
                'payment_method' => $p->payment_method ?? '—',
                'amount' => $p->netAmount(),
                'back' => $p->moneyBackTotal(),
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

    /**
     * "normal-12" or "personal-3": each list has its own categories. A plain number, as in older links, is of the chosen list.
     *
     * @return array{0: string, 1: int}|null the list and the category
     */
    private function pickedCategory(Request $request, string $domain): ?array
    {
        $value = $request->input('category_id');
        if (! is_string($value) || preg_match('/^(?:(normal|personal)-)?(\d+)$/D', $value, $part) !== 1) {
            return null;
        }
        $book = $part[1] ?: ($domain === 'all' ? null : $domain);

        return $book === null || ($domain !== 'all' && $book !== $domain) ? null : [$book, (int) $part[2]];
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
