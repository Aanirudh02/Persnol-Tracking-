<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PersonalExpense;
use App\Services\OptionsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AllExpensesController extends Controller
{
    public function index(Request $request, OptionsService $options): View
    {
        $user = $request->user();
        $period = $request->get('period', 'all');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');
        $typeFilter = $request->get('type', 'all'); // 'all', 'normal', 'personal', 'voluntary', 'archived'
        $customMonth = $request->get('month');
        if ($customMonth && ($period === 'all' || $period === 'month')) {
            $period = 'month';
        }

        if (($fromDate || $toDate) && $period === 'all') {
            $period = 'custom';
        }

        [$startDate, $endDate] = $this->resolveDates($period, $fromDate, $toDate, $customMonth);

        // 1. Normal Expenses query
        $normalQuery = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->with(['category', 'attachments']);

        if ($startDate && $endDate) {
            $normalQuery->whereBetween('date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $normalQuery->where('date', '>=', $startDate);
        } elseif ($endDate) {
            $normalQuery->where('date', '<=', $endDate);
        }

        if ($typeFilter === 'voluntary') {
            $normalQuery->where('is_voluntary', true);
        } elseif ($typeFilter === 'archived') {
            $normalQuery->whereHas('category', fn ($q) => $q->where('is_archived', true));
        }

        $normalExpenses = $normalQuery->orderByDesc('date')->orderByDesc('created_at')->get();

        // 2. Personal Expenses query
        $personalExpenses = collect();
        if ($typeFilter === 'all' || $typeFilter === 'personal' || $typeFilter === 'voluntary') {
            $pQuery = PersonalExpense::query()
                ->where('user_id', $user->id)
                ->with(['category', 'attachments']);

            if ($startDate && $endDate) {
                $pQuery->whereBetween('date', [$startDate, $endDate]);
            } elseif ($startDate) {
                $pQuery->where('date', '>=', $startDate);
            } elseif ($endDate) {
                $pQuery->where('date', '<=', $endDate);
            }

            if ($typeFilter === 'voluntary') {
                $pQuery->where('is_voluntary', true);
            }

            $personalExpenses = $pQuery->orderByDesc('date')->orderByDesc('created_at')->get();
        }

        // Totals
        $normalTotal = (float) $normalExpenses
            ->where('is_voluntary', false)
            ->sum(fn ($expense) => $expense->totalAmount());
        $personalTotal = (float) $personalExpenses
            ->where('is_voluntary', false)
            ->sum(fn ($expense) => $expense->totalAmount());
        $combinedTotal = round($normalTotal + $personalTotal, 2);

        $voluntaryTotal = round(
            $normalExpenses->where('is_voluntary', true)->sum(fn ($expense) => $expense->totalAmount()) +
            $personalExpenses->where('is_voluntary', true)->sum(fn ($expense) => $expense->totalAmount()),
            2
        );

        // Standardized merged stream for list display
        $mergedStream = collect();

        if ($typeFilter !== 'personal') {
            foreach ($normalExpenses as $exp) {
                $mergedStream->push([
                    'id' => $exp->id,
                    'item_type' => 'normal',
                    'date' => $exp->date->toDateString(),
                    'description' => $exp->description ?: ($exp->category?->name ?? 'Expense'),
                    'image_urls' => $exp->imageUrls(),
                    'category' => $exp->category?->label ?? 'No category',
                    'main_category' => $exp->category?->mainName() ?? 'No category',
                    'category_color' => $exp->category?->color ?? '#3b82f6',
                    'main_category_color' => $exp->category?->mainCategory()->color ?? '#3b82f6',
                    'amount' => $exp->totalAmount(),
                    'payment_method' => $exp->payment_method ?: 'Cash',
                    'is_voluntary' => $exp->is_voluntary,
                    'is_approximate' => (bool) $exp->is_approximate,
                    'is_archived' => (bool) ($exp->category?->is_archived),
                    'model' => $exp,
                ]);
            }
        }

        if ($typeFilter !== 'normal' && $typeFilter !== 'archived') {
            foreach ($personalExpenses as $pexp) {
                $mergedStream->push([
                    'id' => $pexp->id,
                    'item_type' => 'personal',
                    'date' => $pexp->date->toDateString(),
                    'description' => $pexp->description ?: ($pexp->category?->name ?? 'Personal Expense'),
                    'image_urls' => $pexp->imageUrls(),
                    'category' => $pexp->category?->label ?? 'Personal',
                    'main_category' => $pexp->category?->mainName() ?? 'Personal',
                    'category_color' => $pexp->category?->color ?? '#ec4899',
                    'main_category_color' => $pexp->category?->mainCategory()->color ?? '#ec4899',
                    'amount' => $pexp->totalAmount(),
                    'payment_method' => $pexp->payment_method ?: 'Cash',
                    'is_voluntary' => $pexp->is_voluntary,
                    'is_approximate' => (bool) $pexp->is_approximate,
                    'is_archived' => (bool) ($pexp->category?->is_archived),
                    'model' => $pexp,
                ]);
            }
        }

        $allTransactions = $mergedStream->sortByDesc('date')->values();

        // Category breakdown
        // Subcategories count under their main category.
        $categoryBreakdown = $allTransactions->groupBy('main_category')->map(function ($group, $catName) use ($combinedTotal) {
            $total = round($group->sum('amount'), 2);
            $pct = $combinedTotal > 0 ? round(($total / $combinedTotal) * 100, 1) : 0;

            return [
                'name' => $catName,
                'count' => $group->count(),
                'total' => $total,
                'percentage' => $pct,
                'color' => $group->first()['main_category_color'] ?? '#64748b',
            ];
        })->sortByDesc('total')->values();

        $categories = ExpenseCategory::query()->whereNull('merged_into_id')->orderBy('name')->get();
        $paymentMethods = $options->names('payment_method');

        return view('finance.all_expenses.index', compact(
            'allTransactions',
            'combinedTotal',
            'normalTotal',
            'personalTotal',
            'voluntaryTotal',
            'categoryBreakdown',
            'categories',
            'paymentMethods',
            'period',
            'fromDate',
            'toDate',
            'customMonth',
            'typeFilter'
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
            'day' => [$today->toDateString(), $today->toDateString()],
            'week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            'custom' => [
                $start ?: null,
                $end ?: null,
            ],
            default => [
                $start ?: null,
                $end ?: null,
            ],
        };
    }
}
