<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\DailyBalance;
use App\Models\DailyRecord;
use App\Models\Expense;
use App\Models\FoodEntry;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\IncomeExpenseTally;
use App\Models\Mistake;
use App\Models\PersonalExpense;
use App\Models\Saving;
use App\Models\ScooterTrip;
use App\Models\Setting;
use App\Services\AccessService;
use App\Services\DailyPromptService;
use App\Services\DailyRegisterService;
use App\Services\DayTimelineService;
use App\Services\FinanceService;
use App\Services\SpendingLimitService;
use App\Services\WalletService;
use App\Support\DateFilter;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        DailyPromptService $promptService,
        DayTimelineService $timelineService,
        WalletService $walletService,
        DailyRegisterService $dailyRegisterService,
        SpendingLimitService $spendingLimits,
        AccessService $access,
        FinanceService $finance
    ) {
        $user = $request->user();
        $today = Carbon::today()->toDateString();
        $date = DateFilter::day($request->input('date')) ?? $today;
        if ($date > $today) {
            $date = $today;
        }

        $period = $request->get('period', 'today');
        if (! in_array($period, ['today', 'week', 'month', 'custom'], true)) {
            $period = 'today';
        }

        $selectedMonth = DateFilter::month($request->input('month')) ?? substr($date, 0, 7);

        if ($period === 'month') {
            $startMonthCarbon = Carbon::parse($selectedMonth.'-01')->startOfMonth();
            $startDate = $startMonthCarbon->toDateString();
            $endDate = $startMonthCarbon->copy()->endOfMonth()->toDateString();
        } elseif ($period === 'custom') {
            $startDate = DateFilter::day($request->input('start_date')) ?? Carbon::parse($date)->startOfMonth()->toDateString();
            $endDate = DateFilter::day($request->input('end_date')) ?? $date;
        } elseif ($period === 'week') {
            $startDate = Carbon::parse($date)->startOfWeek()->toDateString();
            $endDate = Carbon::parse($date)->endOfWeek()->toDateString();
        } else {
            $startDate = $date;
            $endDate = $date;
        }

        $dayRecord = DailyRecord::query()
            ->where('user_id', $user->id)
            ->whereDate('record_date', $date)
            ->first();

        // Viewing a day must not create a record for it; an unsaved one renders the same
        $dayRecord ??= new DailyRecord([
            'user_id' => $user->id,
            'record_date' => $date,
        ]);

        $yesterday = Carbon::parse($date)->subDay()->toDateString();
        $yesterdayRecord = DailyRecord::where('user_id', $user->id)
            ->where('record_date', $yesterday)
            ->first();

        $workings = $timelineService->dayWorkings($user->id, $date);

        $showPersonalInDashboard = (bool) Setting::getVal('show_personal_expenses_in_dashboard', false);

        $spent = fn (string $from, string $to, string $scope = 'countedFor'): array => $finance->sumOf($finance->eachOnce($user->id, $showPersonalInDashboard, $from, $to, $scope));
        $received = fn (string $from, string $to): array => Income::query()->countedFor($user->id)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->netAndBack();
        ['amount' => $expensesTotal, 'back' => $expensesBack] = $spent($startDate, $endDate);
        ['amount' => $moneyReceived, 'back' => $moneyReceivedBack] = $received($startDate, $endDate);

        if ($period === 'today') {
            $snacksCount = $workings['snack_count'];
            $petrolSpent = $workings['fuel'];
            $activitiesCount = Activity::where('user_id', $user->id)->where('date', $date)->count();
            $scooterTripsCount = ScooterTrip::where('user_id', $user->id)->where('date', $date)->count();
            $scooterDistanceKm = (float) ScooterTrip::where('user_id', $user->id)->where('date', $date)->sum('distance_km');
            $mistakesCount = Mistake::where('user_id', $user->id)->where('date', $date)->count();
        } else {
            $snacksCount = FoodEntry::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->where('is_snack', true)->count();
            $petrolSpent = (float) FuelEntry::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->sum('amount');
            $activitiesCount = Activity::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->count();
            $scooterTripsCount = ScooterTrip::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->count();
            $scooterDistanceKm = (float) ScooterTrip::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->sum('distance_km');
            $mistakesCount = Mistake::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->count();
        }

        $closedInPeriod = $spent($startDate, $endDate, 'settledFor');

        $activePrompts = $promptService->getActivePrompts($user->id);
        $timeline = $timelineService->forDate($user->id, $date);

        // Wallets & Current Balances
        $currentBalance = $walletService->currentBalanceTotal($user->id);

        $initialChart = $this->buildSpendingChart($finance, $user->id, '7d', $request, $showPersonalInDashboard);
        $last7Days = $initialChart['labels'];
        $expenseChartData = $initialChart['data'];
        $expenseChartRanges = $initialChart['ranges'];

        $prevDate = Carbon::parse($date)->subDay()->toDateString();
        $nextDate = Carbon::parse($date)->addDay()->toDateString();
        if ($nextDate > $today) {
            $nextDate = $today;
        }
        $isToday = $date === $today;
        $todayRecord = $dayRecord;

        // Weekly and Monthly Totals (always available on dashboard)
        $startOfWeek = Carbon::parse($date)->startOfWeek()->toDateString();
        $endOfWeek = Carbon::parse($date)->endOfWeek()->toDateString();
        $startOfMonth = Carbon::parse($selectedMonth.'-01')->startOfMonth()->toDateString();
        $endOfMonth = Carbon::parse($selectedMonth.'-01')->endOfMonth()->toDateString();

        ['amount' => $weeklyExpensesTotal, 'back' => $weeklyExpensesBack] = $spent($startOfWeek, $endOfWeek);
        ['amount' => $monthlyExpensesTotal, 'back' => $monthlyExpensesBack] = $spent($startOfMonth, $endOfMonth);
        $monthlyVoluntaryExpenses = $spent($startOfMonth, $endOfMonth, 'voluntaryFor')['amount'];
        $closedInMonth = $spent($startOfMonth, $endOfMonth, 'settledFor');

        $monthRows = $this->rows($finance->eachOnce($user->id, $showPersonalInDashboard, $startOfMonth, $endOfMonth));
        $shareOfMonth = fn (Collection $rows): array => [
            'count' => $rows->count(),
            'total' => round($rows->sum('amount'), 2),
            'percentage' => $monthlyExpensesTotal > 0 ? round($rows->sum('amount') / $monthlyExpensesTotal * 100, 1) : 0,
        ];
        $monthlyCategoryBreakdown = $monthRows->groupBy('category')
            ->map(fn (Collection $rows, string $name): array => ['name' => $name, ...$shareOfMonth($rows), 'color' => $rows->first()['color']])
            ->sortByDesc('total')
            ->values();
        $monthlyPaymentBreakdown = $monthRows->groupBy('method')
            ->map(fn (Collection $rows, string $method): array => ['method' => $method, ...$shareOfMonth($rows)])
            ->sortByDesc('total')
            ->values();

        ['amount' => $weeklyIncomeTotal, 'back' => $weeklyIncomeBack] = $received($startOfWeek, $endOfWeek);
        ['amount' => $monthlyIncomeTotal, 'back' => $monthlyIncomeBack] = $received($startOfMonth, $endOfMonth);

        $totalSavingsAvailable = (float) Saving::query()->where('user_id', $user->id)->get()->sum(fn ($s) => $s->netAvailable());
        $totalIncomeTallied = (float) IncomeExpenseTally::query()->where('user_id', $user->id)->sum('allocated_amount');
        $totalIncomeAll = Income::query()->where('user_id', $user->id)->netSum();
        $totalIncomeSurplus = max(0, $totalIncomeAll - $totalIncomeTallied);

        $todayDailyBalance = DailyBalance::query()
            ->where('user_id', $user->id)
            ->where('record_date', $today)
            ->first();

        $dailyRegister = $dailyRegisterService->getRegisterForDate($user, $date);

        $limitsNow = collect(['normal' => 'expenses.view', 'personal' => 'personal-expenses.view'])
            ->filter(fn (string $permission): bool => $access->allowsHere($permission))
            ->map(fn (string $permission, string $book) => $spendingLimits->status($user->id, [], $book))
            ->filter->isNotEmpty();

        return view('dashboard.index', compact(
            'limitsNow',
            'todayRecord',
            'yesterdayRecord',
            'moneyReceived',
            'moneyReceivedBack',
            'expensesTotal',
            'expensesBack',
            'weeklyExpensesTotal',
            'weeklyExpensesBack',
            'monthlyExpensesTotal',
            'monthlyExpensesBack',
            'monthlyVoluntaryExpenses',
            'closedInPeriod',
            'closedInMonth',
            'monthlyCategoryBreakdown',
            'monthlyPaymentBreakdown',
            'weeklyIncomeTotal',
            'weeklyIncomeBack',
            'monthlyIncomeTotal',
            'monthlyIncomeBack',
            'startOfWeek',
            'endOfWeek',
            'startOfMonth',
            'endOfMonth',
            'snacksCount',
            'activitiesCount',
            'scooterTripsCount',
            'scooterDistanceKm',
            'petrolSpent',
            'mistakesCount',
            'activePrompts',
            'timeline',
            'last7Days',
            'expenseChartData',
            'expenseChartRanges',
            'date',
            'prevDate',
            'nextDate',
            'isToday',
            'workings',
            'period',
            'selectedMonth',
            'startDate',
            'endDate',
            'currentBalance',
            'totalSavingsAvailable',
            'totalIncomeTallied',
            'totalIncomeSurplus',
            'todayDailyBalance',
            'dailyRegister'
        ));
    }

    public function chartData(Request $request, FinanceService $finance): JsonResponse
    {
        $range = is_string($request->input('range')) ? $request->input('range') : '7d';
        $includePersonal = (bool) Setting::getVal('show_personal_expenses_in_dashboard', false);
        $chart = $this->buildSpendingChart($finance, $request->user()->id, $range, $request, $includePersonal);
        $total = round(array_sum($chart['data']), 2);

        return response()->json([
            'range' => $range,
            'labels' => $chart['labels'],
            'data' => $chart['data'],
            'ranges' => $chart['ranges'],
            'total' => $total,
            'title' => $chart['title'],
            'sub' => $chart['sub'].' (Total: ₹'.number_format($total, 2).')',
        ]);
    }

    /**
     * Category breakdown (and items) for one clicked chart bar.
     */
    public function chartBreakdown(Request $request, FinanceService $finance): JsonResponse
    {
        $validated = $request->validate([
            'start' => 'required|date',
            'end' => 'required|date|after_or_equal:start',
        ]);

        $userId = $request->user()->id;
        $includePersonal = (bool) Setting::getVal('show_personal_expenses_in_dashboard', false);

        $expenses = $this->rows($finance->eachOnce($userId, $includePersonal, $validated['start'], $validated['end']))
            ->map(fn (array $row): array => [...$row, 'date' => $row['date']?->format('d M Y')]);

        $total = round($expenses->sum('amount'), 2);
        $categories = $expenses->groupBy('category')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'color' => $items->first()['color'],
                'count' => $items->count(),
                'total' => round($items->sum('amount'), 2),
                'percentage' => $total > 0 ? round($items->sum('amount') / $total * 100, 1) : 0,
            ])
            ->sortByDesc('total')
            ->values();

        $start = Carbon::parse($validated['start']);
        $end = Carbon::parse($validated['end']);

        return response()->json([
            'title' => $start->isSameDay($end) ? $start->format('D, d M Y') : $start->format('d M').' – '.$end->format('d M Y'),
            'total' => $total,
            'categories' => $categories,
            'expenses' => $expenses->values(),
        ]);
    }

    /**
     * The expenses of FinanceService::eachOnce(), the latest first.
     *
     * @param  array<string, Builder<Expense>|Builder<PersonalExpense>>  $queries
     * @return Collection<int, array{category: string, color: string, method: string, description: string, date: CarbonInterface|null, amount: float, back: float, url: string}>
     */
    private function rows(array $queries): Collection
    {
        return collect($queries)->flatMap(fn (Builder $query, string $book): Collection => $query
            ->with(['category.parent', 'moneyBacks'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->toBase()
            ->map(fn (Expense|PersonalExpense $expense): array => [
                'category' => ($book === 'personal' ? 'Personal · ' : '').($expense->category?->mainName() ?? 'No category'),
                'color' => $expense->category?->mainCategory()->color ?? ($book === 'personal' ? '#ec4899' : '#64748b'),
                'method' => $expense->payment_method ?: 'Other',
                'description' => $expense->description ?? ($book === 'personal' ? 'Personal expense' : 'Expense'),
                'date' => $expense->date,
                'amount' => $expense->netAmount(),
                'back' => $expense->moneyBackTotal(),
                'url' => route($book === 'personal' ? 'personal-expenses.show' : 'expenses.show', $expense),
            ]));
    }

    /**
     * Build the spending chart buckets for a range, each expense once.
     *
     * @return array{labels: array<int, string>, data: array<int, float>, ranges: array<int, array{start: string, end: string}>, title: string, sub: string}
     */
    private function buildSpendingChart(FinanceService $finance, int $userId, string $range, Request $request, bool $includePersonal): array
    {
        $today = Carbon::today();
        $monthly = false;

        if ($range === 'week') {
            $refDate = Carbon::parse(DateFilter::day($request->input('date')) ?? $today);
            $start = $refDate->copy()->startOfWeek();
            $end = $start->copy()->endOfWeek()->startOfDay();
            $title = 'This Week Spending';
            $sub = $start->format('d M').' - '.$end->format('d M Y');
            $labelFormat = 'D (d M)';
        } elseif ($range === 'month') {
            $start = Carbon::parse((DateFilter::month($request->input('month')) ?? $today->format('Y-m')).'-01');
            $end = $start->copy()->endOfMonth()->startOfDay();
            $title = $start->format('F Y').' Daily Spending';
            $sub = $start->format('01 M').' - '.$end->format('d M Y');
            $labelFormat = 'd M';
        } elseif ($range === 'custom') {
            $start = Carbon::parse(DateFilter::day($request->input('start_date')) ?? $today->copy()->subDays(14)->toDateString());
            $end = Carbon::parse(DateFilter::day($request->input('end_date')) ?? $today->toDateString());
            if ($start->gt($end)) {
                [$start, $end] = [$end, $start];
            }
            // Keep the chart readable and the work bounded
            if ($start->diffInDays($end) > 366) {
                $start = $end->copy()->subDays(366);
            }
            $title = 'Custom Range Spending';
            $sub = $start->format('d M Y').' - '.$end->format('d M Y');
            $labelFormat = $start->diffInDays($end) > 31 ? 'd M' : 'D, d M';
        } elseif ($range === 'year') {
            // A made-up year would be walked through day by day, so only real ones
            $year = (int) $request->input('year', $today->year);
            $year = $year >= 2000 && $year <= 2100 ? $year : $today->year;
            $start = Carbon::create($year, 1, 1)->startOfDay();
            $end = Carbon::create($year, 12, 31)->startOfDay();
            $title = $year.' Monthly Spending';
            $sub = 'Jan '.$year.' - Dec '.$year;
            $labelFormat = 'M Y';
            $monthly = true;
        } else {
            $start = $today->copy()->subDays(6);
            $end = $today->copy();
            $title = '7-Day Spending';
            $sub = 'Daily expenses breakdown';
            $labelFormat = 'D, M j';
        }

        $dailyTotals = [];
        foreach ($finance->eachOnce($userId, $includePersonal, $start->toDateString(), $end->toDateString()) as $query) {
            foreach ($query->with('moneyBacks')->get(['id', 'date', 'amount', 'gst_amount']) as $expense) {
                $day = $expense->date->toDateString();
                $dailyTotals[$day] = ($dailyTotals[$day] ?? 0) + $expense->netAmount();
            }
        }

        $labels = [];
        $data = [];
        $ranges = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $bucketEnd = $monthly ? $cursor->copy()->endOfMonth()->startOfDay() : $cursor->copy();
            $sum = 0.0;
            for ($day = $cursor->copy(); $day->lte($bucketEnd); $day->addDay()) {
                $sum += (float) ($dailyTotals[$day->toDateString()] ?? 0);
            }

            $labels[] = $cursor->format($labelFormat);
            $data[] = round($sum, 2);
            $ranges[] = ['start' => $cursor->toDateString(), 'end' => $bucketEnd->toDateString()];
            $cursor = $bucketEnd->copy()->addDay();
        }

        return compact('labels', 'data', 'ranges', 'title', 'sub');
    }
}
