<?php

namespace App\Http\Controllers;

use App\Models\DailyBalance;
use App\Models\Expense;
use App\Models\Income;
use App\Models\LookupOption;
use App\Models\Setting;
use App\Services\AccessService;
use App\Services\DailyRegisterService;
use App\Services\OptionsService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DailyBalanceController extends Controller
{
    /** Printed lines that fit on one A4 page of the statement (a plain row is one line). */
    private const STATEMENT_LINES_PER_PAGE = 40;

    /** The first page of each section also carries its heading and summary cards. */
    private const STATEMENT_LINES_FIRST_PAGE = 30;

    private const DEFAULT_METHODS = ['Cash', 'UPI', 'Card', 'Bank Transfer', 'Other'];

    public function __construct(
        private readonly OptionsService $options,
        private readonly WalletService $wallets,
        private readonly DailyRegisterService $registerService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        // 1. Available & Active Categories
        $allPaymentMethods = $this->options->for('payment_method', $user->id);
        $allMethodNames = $allPaymentMethods->pluck('name')->all();
        if (empty($allMethodNames)) {
            $allMethodNames = self::DEFAULT_METHODS;
        }

        $activeCategories = $this->registerService->getActiveCategories($user->id);

        // 2. Selected Date & Month Range
        $today = Carbon::today();
        $todayStr = $today->toDateString();

        $selectedDateStr = $request->get('date', $todayStr);
        try {
            $selectedDate = Carbon::parse($selectedDateStr);
        } catch (\Throwable) {
            $selectedDate = $today->copy();
            $selectedDateStr = $todayStr;
        }

        $month = $request->get('month', $selectedDate->format('Y-m'));
        $startOfMonth = Carbon::parse($month.'-01')->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        // Limit the history table up to today if viewing current month, or end of month if past month
        $maxHistoryDate = $today->format('Y-m') === $month
            ? ($selectedDate->gt($today) ? $selectedDate->copy() : $today->copy())
            : $endOfMonth->copy();

        // 3. Compute Full Daily Register Ledger via DailyRegisterService
        $calc = $this->registerService->computeDailyRegisterForMonth(
            $user,
            $startOfMonth,
            $maxHistoryDate,
            $activeCategories,
            $selectedDate
        );

        $days = $calc['days'];
        $selectedDayData = $calc['selectedDayData'];
        $totMonthInflow = $calc['totMonthInflow'];
        $totMonthOutflow = $calc['totMonthOutflow'];
        $totMonthAdjustment = $calc['totMonthAdjustment'];
        $runningCategoryBalances = $calc['runningBalances'];

        // Selected Day Data
        $selectedDayData = $days[$selectedDateStr] ?? null;

        // Tomorrow's Rollover Preview (derived from today's closing, showing expected next day opening)
        $todayData = $days[$todayStr] ?? null;
        $tomorrowDateStr = $today->copy()->addDay()->toDateString();
        $tomorrowPreview = null;
        if ($todayData) {
            $tomorrowCategories = [];
            foreach ($activeCategories as $cat) {
                $tomorrowCategories[$cat] = $todayData['categories'][$cat]['carry_forward'] ?? $todayData['categories'][$cat]['closing'] ?? 0.0;
            }
            $tomorrowPreview = [
                'date' => $today->copy()->addDay(),
                'date_str' => $tomorrowDateStr,
                'categories' => $tomorrowCategories,
                'total' => $todayData['total']['carry_forward'] ?? $todayData['total']['closing'] ?? 0.0,
            ];
        }

        // 7. Detailed Transactions on Selected Date
        $selectedDayIncomes = Income::query()
            ->where('user_id', $user->id)
            ->where('date', $selectedDateStr)
            ->orderBy('id', 'desc')
            ->get();

        $selectedDayExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->where('date', $selectedDateStr)
            ->whereNull('parent_id')
            ->where('is_unlogged', false)
            ->inLiveCategory()
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->where(fn ($q) => $q->whereNull('paid_by_type')->orWhere('paid_by_type', '!=', 'friend'))
            ->orderBy('time', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Prev and Next dates for navigation
        $prevDate = $selectedDate->copy()->subDay()->toDateString();
        $nextDate = $selectedDate->copy()->addDay()->toDateString();

        $canChangeForAll = app(AccessService::class)->allowsHere('shared-settings.edit');

        return view('finance.daily_balances.index', compact(
            'canChangeForAll',
            'days',
            'month',
            'todayStr',
            'selectedDate',
            'selectedDateStr',
            'selectedDayData',
            'todayData',
            'tomorrowPreview',
            'activeCategories',
            'allPaymentMethods',
            'selectedDayIncomes',
            'selectedDayExpenses',
            'prevDate',
            'nextDate'
        ));
    }

    /**
     * Dedicated live breakdown page for Today's Cash & UPI Register flow.
     */
    public function today(Request $request): View
    {
        $user = $request->user();

        // 1. Available & Active tracked Categories
        $allPaymentMethods = $this->options->for('payment_method', $user->id);
        $allMethodNames = $allPaymentMethods->pluck('name')->all();
        if (empty($allMethodNames)) {
            $allMethodNames = self::DEFAULT_METHODS;
        }

        $activeCategories = Setting::getVal('daily_register_categories', ['Cash', 'UPI']);
        if (! is_array($activeCategories) || empty($activeCategories)) {
            $activeCategories = ['Cash', 'UPI'];
        }
        $activeCategories = array_values(array_intersect($activeCategories, $allMethodNames));
        if (empty($activeCategories)) {
            $activeCategories = ['Cash', 'UPI'];
        }

        $today = Carbon::today();
        $todayStr = $today->toDateString();

        // Incomes for today
        $todayIncomes = Income::query()
            ->where('user_id', $user->id)
            ->where('date', $todayStr)
            ->with('category')
            ->orderByDesc('id')
            ->get();

        // Expenses for today
        $todayExpenses = Expense::query()
            ->where('user_id', $user->id)
            ->where('date', $todayStr)
            ->whereNull('parent_id')
            ->where('is_unlogged', false)
            ->inLiveCategory()
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->where(fn ($q) => $q->whereNull('paid_by_type')->orWhere('paid_by_type', '!=', 'friend')) // friend paid the whole bill: nothing left your wallet
            ->with(['category', 'friendSplits.friend'])
            ->orderByDesc('id')
            ->get();

        // Saved today record
        $savedToday = DailyBalance::query()
            ->where('user_id', $user->id)
            ->where('record_date', $todayStr)
            ->first();

        // Openings and adjustments come from the register, which carries balances day to day
        $registerToday = $this->registerService->getRegisterForDate($user, $today)['categories'] ?? [];

        $categoriesBreakdown = [];
        $totalOpening = 0.0;
        $totalInflow = 0.0;
        $totalOutflow = 0.0;
        $totalNetFlow = 0.0;
        $totalClosing = 0.0;

        foreach ($activeCategories as $cat) {
            $catIncomes = $todayIncomes->filter(fn ($i) => ($i->payment_method ?: 'Cash') === $cat);

            $catExpensesList = [];
            $outflow = 0.0;
            foreach ($todayExpenses as $exp) {
                $bd = $exp->paymentBreakdownAmounts();
                if (isset($bd[$cat]) && (float) $bd[$cat] > 0) {
                    $amt = (float) $bd[$cat];
                    $outflow += $amt;
                    $catExp = clone $exp;
                    $catExp->display_amount = $amt;
                    $catExpensesList[] = $catExp;
                }
            }

            // Phase 2.5b: change by another method, given back, refund and paid back
            $moneyBackItems = collect($registerToday[$cat]['income_items'] ?? [])
                ->filter(fn (array $item): bool => isset($item['kind']))
                ->map(fn (array $item): array => ['label' => $item['source'], 'amount' => (float) $item['amount'], 'is_in' => true])
                ->merge(collect($registerToday[$cat]['expense_items'] ?? [])
                    ->filter(fn (array $item): bool => isset($item['kind']))
                    ->map(fn (array $item): array => ['label' => $item['description'], 'amount' => (float) $item['amount'], 'is_in' => false]))
                ->values();

            $inflow = (float) $catIncomes->sum('amount') + (float) ($registerToday[$cat]['money_back_in'] ?? 0.0);
            $outflow = round($outflow + (float) ($registerToday[$cat]['money_back_out'] ?? 0.0), 2);

            $opening = (float) ($registerToday[$cat]['opening'] ?? 0.0);
            $adjustment = (float) ($registerToday[$cat]['adjustment'] ?? 0.0);
            $adjNote = $registerToday[$cat]['adjustment_note'] ?? null;
            $netFlow = round($inflow - $outflow, 2);
            $closing = round($opening + $inflow - $outflow + $adjustment, 2);

            $categoriesBreakdown[$cat] = [
                'name' => $cat,
                'opening' => round($opening, 2),
                'inflow' => round($inflow, 2),
                'outflow' => round($outflow, 2),
                'net_flow' => $netFlow,
                'adjustment' => round($adjustment, 2),
                'adjustment_note' => $adjNote,
                'closing' => $closing,
                'incomes' => $catIncomes,
                'expenses' => collect($catExpensesList),
                'money_back_items' => $moneyBackItems,
            ];

            $totalOpening += $opening;
            $totalInflow += $inflow;
            $totalOutflow += $outflow;
            $totalNetFlow += $netFlow;
            $totalClosing += $closing;
        }

        $totals = [
            'opening' => round($totalOpening, 2),
            'inflow' => round($totalInflow, 2),
            'outflow' => round($totalOutflow, 2),
            'net_flow' => round($totalNetFlow, 2),
            'closing' => round($totalClosing, 2),
        ];

        return view('finance.daily_balances.today', compact(
            'today',
            'categoriesBreakdown',
            'totals',
            'activeCategories',
            'todayIncomes',
            'todayExpenses',
            'savedToday'
        ));
    }

    /**
     * Printable Daily Cash Register statement for a date range. Rendered on demand
     * (browser "Save as PDF") and never stored.
     */
    public function statement(Request $request): View
    {
        $user = $request->user();
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'types' => ['nullable', 'array'],
            'types.*' => ['string', 'max:50'],
        ]);

        $from = Carbon::parse($validated['from'])->startOfDay();
        $to = Carbon::parse($validated['to'])->startOfDay();
        if ($to->gt(Carbon::today())) {
            $to = Carbon::today();
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(366);
        }

        $range = $this->registerService->computeRange($user, $from, $to);
        $types = array_values(array_intersect($validated['types'] ?? $range['categories'], $range['categories']));
        if ($types === []) {
            $types = $range['categories'];
        }

        $incomes = Income::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['category', 'tallies.expense'])
            ->orderBy('date')
            ->orderBy('time')
            ->get();

        $expenses = Expense::query()
            ->where('user_id', $user->id)
            ->whereNull('parent_id')
            ->where('is_unlogged', false)
            ->inLiveCategory()
            ->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false))
            ->where(fn ($q) => $q->whereNull('paid_by_type')->orWhere('paid_by_type', '!=', 'friend'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['category', 'incomeTallies.income.tallies'])
            ->orderBy('date')
            ->orderBy('time')
            ->get();

        $adjustments = collect($range['days'])
            ->flatMap(fn (array $day): array => collect($day['categories'])
                ->filter(fn (array $cat, string $name): bool => in_array($name, $types, true) && ((float) $cat['adjustment'] !== 0.0 || filled($cat['adjustment_note'])))
                ->map(fn (array $cat, string $name): array => [
                    'date' => $day['date'],
                    'type' => $name,
                    'amount' => (float) $cat['adjustment'],
                    'note' => $cat['adjustment_note'],
                ])
                ->values()
                ->all())
            ->values();

        $dayNotes = collect($range['days'])->filter(fn (array $day): bool => filled($day['notes']))->map(fn (array $day): array => [
            'date' => $day['date'],
            'note' => $day['notes'],
        ])->values();

        $typeIncomes = $incomes->filter(fn (Income $income): bool => in_array($income->payment_method ?: 'Cash', $types, true))->values();
        $typeExpenses = $expenses->filter(fn (Expense $expense): bool => array_intersect(array_keys($expense->paymentBreakdownAmounts()), $types) !== [])->values();
        $ledgers = collect($types)->mapWithKeys(fn (string $type): array => [$type => $this->statementLedger($range['days'], $type, $to)])->all();

        $incomeList = $this->statementList(
            $typeIncomes,
            $to,
            fn (Income $income): float => (float) $income->amount,
            fn (Income $income): int => 1 + $income->tallies->count() + (mb_strlen((string) $income->source.' '.$income->description) > 60 ? 1 : 0),
        );
        $expenseList = $this->statementList(
            $typeExpenses,
            $to,
            fn (Expense $expense): float => (float) collect($expense->paymentBreakdownAmounts())->only($types)->sum(),
            fn (Expense $expense): int => max(1, $expense->incomeTallies->count()) + (mb_strlen((string) $expense->description) > 50 ? 1 : 0),
        );

        // Phase 2.5b: change by another method, given back, refund and paid back have their own list
        $moneyBackRows = collect($range['days'])
            ->flatMap(fn (array $day): array => collect($day['categories'])
                ->only($types)
                ->flatMap(fn (array $cat, string $type): array => collect($cat['income_items'] ?? [])
                    ->filter(fn (array $item): bool => isset($item['kind']))
                    ->map(fn (array $item): array => ['date' => $day['date'], 'type' => $type, 'label' => $item['source'], 'amount' => (float) $item['amount'], 'is_in' => true])
                    ->merge(collect($cat['expense_items'] ?? [])
                        ->filter(fn (array $item): bool => isset($item['kind']))
                        ->map(fn (array $item): array => ['date' => $day['date'], 'type' => $type, 'label' => $item['description'], 'amount' => (float) $item['amount'], 'is_in' => false]))
                    ->all())
                ->all())
            ->values();
        $moneyBackIn = round((float) $moneyBackRows->where('is_in', true)->sum('amount'), 2);
        $moneyBackOut = round((float) $moneyBackRows->where('is_in', false)->sum('amount'), 2);

        // The lists must add up to the register's own income and expense for the same types.
        $registerIncome = round(collect($ledgers)->sum(fn (array $ledger): float => $ledger['grand_total']['inflow']) - $moneyBackIn, 2);
        $registerExpense = round(collect($ledgers)->sum(fn (array $ledger): float => $ledger['grand_total']['outflow']) - $moneyBackOut, 2);

        return view('finance.daily_balances.statement', [
            'from' => $from,
            'to' => $to,
            'days' => $range['days'],
            'types' => $types,
            'incomes' => $incomes,
            'expenses' => $expenses,
            'adjustments' => $adjustments,
            'dayNotes' => $dayNotes,
            'ledgers' => $ledgers,
            'incomeList' => $incomeList,
            'expenseList' => $expenseList,
            'registerIncome' => $registerIncome,
            'registerExpense' => $registerExpense,
            'moneyBackRows' => $moneyBackRows,
            'moneyBackIn' => $moneyBackIn,
            'moneyBackOut' => $moneyBackOut,
        ]);
    }

    /**
     * One payment type's register for printing: each month starts a new page, a month that does
     * not fit on one sheet (STATEMENT_LINES_PER_PAGE) continues on the next, and every page, month
     * and the whole range get their own total (before, income, expense, adjustment, after).
     *
     * @param  array<string, array<string, mixed>>  $days
     * @return array{pages: array<int, array{month: string, rows: array<int, array<string, mixed>>, page_total: array<string, float>, month_total: array<string, mixed>|null}>, months: array<int, array<string, mixed>>, grand_total: array<string, float>}
     */
    private function statementLedger(array $days, string $type, Carbon $to): array
    {
        $rows = collect($days)
            ->filter(fn (array $day): bool => isset($day['categories'][$type]))
            ->map(fn (array $day): array => ['date' => $day['date'], ...$day['categories'][$type]])
            ->values();

        $months = $rows->groupBy(fn (array $row): string => $row['date']->format('Y-m'))
            ->map(function ($monthRows, string $monthKey) use ($to): array {
                $lastDate = $monthRows->last()['date'];
                $isPartial = $lastDate->isSameMonth($to) && $to->day < $to->daysInMonth;

                return [
                    'key' => $monthKey,
                    'label' => $lastDate->format('F Y').($isPartial ? ' (till '.$to->format('d M').')' : ''),
                    'is_partial' => $isPartial,
                    'rows' => $monthRows->values()->all(),
                    ...$this->statementTotals($monthRows->all()),
                ];
            })
            ->values();

        $pages = [];
        foreach ($months as $monthIndex => $month) {
            $chunks = $this->chunkByPrintedLines(
                $month['rows'],
                fn (array $row): int => 1
                    + ((float) ($row['separate_inflow'] ?? 0) > 0 ? 1 : 0)
                    + (abs((float) ($row['carry_forward'] ?? $row['closing']) - (float) $row['closing']) >= 0.01 ? 1 : 0)
                    + max(0, (int) ceil(mb_strlen((string) ($row['adjustment_note'] ?? '')) / 30) - 1),
                $monthIndex === 0 ? self::STATEMENT_LINES_FIRST_PAGE : self::STATEMENT_LINES_PER_PAGE,
            );
            foreach ($chunks as $index => $chunk) {
                $pages[] = [
                    'month' => $month['label'],
                    'rows' => $chunk,
                    'page_total' => $this->statementTotals($chunk),
                    'month_total' => $index === array_key_last($chunks) ? $month : null,
                ];
            }
        }

        return [
            'pages' => $pages,
            'months' => $months->map(fn (array $month): array => collect($month)->except('rows')->all())->all(),
            'grand_total' => $this->statementTotals($rows->all()),
        ];
    }

    /**
     * Income or expense list for printing, split like the register: each month starts a new page,
     * a page ends when it is full, and every page and month gets its own total.
     *
     * @param  Collection<int, Income|Expense>  $items
     * @param  callable(Income|Expense): float  $amount
     * @param  callable(Income|Expense): int  $lines
     * @return array{pages: array<int, array{month: string, items: array<int, Income|Expense>, page_total: float, page_count: int, month_total: array{label: string, count: int, total: float, is_partial: bool, is_single_page: bool}|null}>, months: array<int, array{label: string, count: int, total: float, is_partial: bool}>, total: float, count: int}
     */
    private function statementList(Collection $items, Carbon $to, callable $amount, callable $lines): array
    {
        $pages = [];
        $months = [];
        foreach ($items->groupBy(fn ($item): string => $item->date->format('Y-m'))->values() as $monthIndex => $monthItems) {
            $lastDate = $monthItems->last()->date;
            $isPartial = $lastDate->isSameMonth($to) && $to->day < $to->daysInMonth;
            $month = [
                'label' => $lastDate->format('F Y').($isPartial ? ' (till '.$to->format('d M').')' : ''),
                'count' => $monthItems->count(),
                'total' => round($monthItems->sum($amount), 2),
                'is_partial' => $isPartial,
            ];
            $months[] = $month;

            $chunks = $this->chunkByPrintedLines($monthItems->all(), $lines, $monthIndex === 0 ? self::STATEMENT_LINES_FIRST_PAGE : self::STATEMENT_LINES_PER_PAGE);
            foreach ($chunks as $index => $chunk) {
                $pages[] = [
                    'month' => $month['label'],
                    'items' => $chunk,
                    'page_total' => round(collect($chunk)->sum($amount), 2),
                    'page_count' => count($chunk),
                    'month_total' => $index === array_key_last($chunks) ? [...$month, 'is_single_page' => count($chunks) === 1] : null,
                ];
            }
        }

        return [
            'pages' => $pages,
            'months' => $months,
            'total' => round($items->sum($amount), 2),
            'count' => $items->count(),
        ];
    }

    /**
     * Split rows into printed pages: a page ends when the next row would not fit. The first page
     * has room for $firstPageLines, the next ones for STATEMENT_LINES_PER_PAGE.
     *
     * @template TRow
     *
     * @param  array<int, TRow>  $rows
     * @param  callable(TRow): int  $lines
     * @return array<int, array<int, TRow>>
     */
    private function chunkByPrintedLines(array $rows, callable $lines, int $firstPageLines): array
    {
        $chunks = [];
        $chunk = [];
        $used = 0;
        foreach (array_values($rows) as $row) {
            $budget = $chunks === [] ? $firstPageLines : self::STATEMENT_LINES_PER_PAGE;
            $weight = max(1, $lines($row));
            if ($chunk !== [] && $used + $weight > $budget) {
                $chunks[] = $chunk;
                $chunk = [];
                $used = 0;
            }
            $chunk[] = $row;
            $used += $weight;
        }
        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{opening: float, inflow: float, outflow: float, adjustment: float, closing: float}
     */
    private function statementTotals(array $rows): array
    {
        $rows = collect($rows);

        return [
            'opening' => (float) ($rows->first()['opening'] ?? 0),
            'inflow' => (float) $rows->sum('inflow'),
            'outflow' => (float) $rows->sum('outflow'),
            'adjustment' => (float) $rows->sum('adjustment'),
            'closing' => (float) ($rows->last()['closing'] ?? 0),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'record_date' => ['nullable', 'date'],
            'date' => ['nullable', 'date'],
            'categories' => ['nullable', 'array'],
            'opening_balance' => ['nullable', 'numeric'],
            'manual_adjustment' => ['nullable', 'numeric'],
            'closing_balance' => ['nullable', 'numeric'],
            'is_opening_manual' => ['nullable', 'boolean'],
            'is_closing_manual' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]);

        $recordDate = $validated['record_date'] ?? $validated['date'] ?? Carbon::today()->toDateString();

        $recordDate = Carbon::parse($recordDate)->toDateString();

        // record_date is a date cast, so match on the day rather than the raw string
        $record = DailyBalance::query()
            ->where('user_id', $user->id)
            ->whereDate('record_date', $recordDate)
            ->first() ?? new DailyBalance(['user_id' => $user->id, 'record_date' => $recordDate]);

        // The day as computed now: what the opening and closing would be without manual values
        $computedDay = $this->registerService->getRegisterForDate($user, $recordDate)['categories'] ?? [];

        $categoriesInput = $validated['categories'] ?? [];
        $existingCategoriesData = $record->categories_data ?? [];

        $totalOpening = 0.0;
        $totalAdjustment = 0.0;
        $totalClosing = 0.0;
        $hasCategoryUpdates = false;

        foreach ($categoriesInput as $catName => $fields) {
            $hasCategoryUpdates = true;
            $currentCat = $existingCategoriesData[$catName] ?? [];

            $opening = array_key_exists('opening', $fields) && $fields['opening'] !== null && $fields['opening'] !== ''
                ? (float) $fields['opening']
                : (float) ($currentCat['opening'] ?? 0.0);

            $adjustment = array_key_exists('adjustment', $fields) && $fields['adjustment'] !== null && $fields['adjustment'] !== ''
                ? (float) $fields['adjustment']
                : (float) ($currentCat['adjustment'] ?? 0.0);

            $closing = array_key_exists('closing', $fields) && $fields['closing'] !== null && $fields['closing'] !== ''
                ? (float) $fields['closing']
                : (float) ($currentCat['closing'] ?? 0.0);

            $adjNote = array_key_exists('adjustment_note', $fields) && filled($fields['adjustment_note'])
                ? trim((string) $fields['adjustment_note'])
                : null;

            // An opening or closing that differs from the computed one is the user's own figure
            $computedCat = $computedDay[$catName] ?? null;
            $isOpeningManual = array_key_exists('is_opening_manual', $fields)
                ? ! empty($fields['is_opening_manual'])
                : ($computedCat !== null && abs($opening - (float) $computedCat['automatic_opening']) >= 0.01);
            $isClosingManual = array_key_exists('is_closing_manual', $fields)
                ? ! empty($fields['is_closing_manual'])
                : ($computedCat !== null && abs($closing - ($opening + (float) $computedCat['inflow'] - (float) $computedCat['outflow'] + $adjustment)) >= 0.01);

            $existingCategoriesData[$catName] = [
                'opening' => round($opening, 2),
                'adjustment' => round($adjustment, 2),
                'adjustment_note' => $adjNote,
                'closing' => round($closing, 2),
                'is_opening_manual' => $isOpeningManual,
                'is_closing_manual' => $isClosingManual,
            ];

            $totalOpening += $opening;
            $totalAdjustment += $adjustment;
            $totalClosing += $closing;
        }

        if ($hasCategoryUpdates) {
            $record->categories_data = $existingCategoriesData;
            $record->opening_balance = $totalOpening;
            $record->manual_adjustment = $totalAdjustment;
            $record->closing_balance = $totalClosing;
            $record->is_opening_manual = false;
            $record->is_closing_manual = false;
        } else {
            // Direct overall adjustment (legacy or single input)
            if (array_key_exists('opening_balance', $validated) && $validated['opening_balance'] !== null) {
                $record->opening_balance = (float) $validated['opening_balance'];
                $record->is_opening_manual = true;
            }

            if (array_key_exists('manual_adjustment', $validated) && $validated['manual_adjustment'] !== null) {
                $record->manual_adjustment = (float) $validated['manual_adjustment'];
            }

            if (array_key_exists('closing_balance', $validated) && $validated['closing_balance'] !== null) {
                $record->closing_balance = (float) $validated['closing_balance'];
                $record->is_closing_manual = true;
            }
        }

        if (array_key_exists('notes', $validated)) {
            $record->notes = $validated['notes'];
        }

        $record->save();

        return redirect()->route('daily-balances.index', ['date' => $recordDate])
            ->with('success', 'Daily balance register updated for '.Carbon::parse($recordDate)->format('d M Y').'.');
    }

    /**
     * Which payment types the register shows, for everybody.
     */
    public function updateCategories(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', Rule::in(LookupOption::query()->where('type', 'payment_method')->pluck('name')->concat(self::DEFAULT_METHODS))],
        ]);

        Setting::setVal('daily_register_categories', $validated['categories'], 'json', 'finance', 'Active payment categories in Daily Cash Register');

        return back()->with('success', 'Daily cash register payment categories updated.');
    }

    public function reconcile(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Reset any frozen manual closing flags so all records dynamically calculate
        DailyBalance::query()
            ->where('user_id', $user->id)
            ->get()
            ->each(function (DailyBalance $record): void {
                $catData = $record->categories_data ?? [];
                $changed = false;
                foreach ($catData as $cat => &$info) {
                    if (! empty($info['is_closing_manual'])) {
                        $info['is_closing_manual'] = false;
                        $changed = true;
                    }
                }
                unset($info);

                if ($record->is_closing_manual) {
                    $record->is_closing_manual = false;
                    $changed = true;
                }

                if ($changed) {
                    $record->categories_data = $catData;
                    $record->save();
                }
            });

        return back()->with('success', '🔄 Daily register reconciled successfully! Inflows, outflows, and adjustments are now dynamically tallied.');
    }
}
