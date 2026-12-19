<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\Mistake;
use App\Models\PersonalExpense;
use App\Models\ScooterTrip;
use App\Services\AccessService;
use App\Services\ReportCharts;
use App\Services\ReportService;
use App\Support\DateFilter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $filter = $request->get('preset', 'this_month');
        $expenseType = $request->get('expense_type', 'normal');
        if (! in_array($expenseType, ['normal', 'personal'], true)) {
            $expenseType = 'normal';
        }

        [$startDate, $endDate] = $this->resolveDateRange($filter, $request->from_date, $request->to_date);

        if ($expenseType === 'personal') {
            $expenses = PersonalExpense::where('user_id', $user->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->with('category')
                ->orderBy('date')
                ->get();
            $totalExpenses = (float) $expenses->sum('amount');
        } else {
            $expenses = Expense::where('user_id', $user->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->whereNull('parent_id')
                ->with('category')
                ->orderBy('date')
                ->get();
            $totalExpenses = (float) $expenses->sum(fn (Expense $expense): float => $expense->totalAmount());
        }

        $incomes = Income::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->with('category')
            ->orderBy('date')
            ->get();

        $trips = ScooterTrip::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        $fuelEntries = FuelEntry::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->get();

        $mistakes = Mistake::where('user_id', $user->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->with('category')
            ->orderBy('date')
            ->get();

        $totalIncome = $incomes->sum('amount');
        $totalDistance = $trips->sum('distance_km');
        $totalPetrol = $fuelEntries->sum('amount');

        return view('reports.index', compact(
            'filter',
            'expenseType',
            'startDate',
            'endDate',
            'expenses',
            'incomes',
            'trips',
            'fuelEntries',
            'mistakes',
            'totalExpenses',
            'totalIncome',
            'totalDistance',
            'totalPetrol'
        ));
    }

    /**
     * "Make a PDF": the dates, what goes in, and what it comes to now.
     */
    public function make(Request $request, ReportService $reports): View
    {
        [$dates, $put, $show] = $this->choices($request, $reports);
        $userId = $request->user()->id;
        $parts = $reports->parts();

        return view('reports.make', [
            'dates' => $dates,
            'parts' => $parts,
            'put' => $put,
            'show' => $show,
            'money' => $reports->money($userId, $dates, array_keys($parts), in_array('personal', $put, true)),
            'limitCount' => isset($parts[ReportService::LIMITS]) ? $reports->limits($userId, $dates)->unique(fn (array $row): string => $row['book'].'|'.$row['label'])->count() : 0,
        ]);
    }

    /**
     * The sheet the browser saves as PDF.
     */
    public function pdf(Request $request, ReportService $reports, ReportCharts $charts): View|RedirectResponse
    {
        [$dates, $put, $show] = $this->choices($request, $reports);
        if ($put === []) {
            return redirect()->route('reports.make', $request->query())->with('error', 'Tick at least one report.');
        }
        $userId = $request->user()->id;
        $parts = $reports->parts();
        $withPersonal = in_array('personal', $put, true);
        $money = $reports->money($userId, $dates, $put, $withPersonal);
        $against = $left = $narrow = null;
        if (in_array('charts', $show, true) && isset($money['income'], $parts['expenses'])) {
            $expenses = $money['expenses']['rows'] ?? $reports->money($userId, $dates, ['expenses'], false)['expenses']['rows'];
            [$left, $narrow] = [$charts->left($money['income']['rows'], $expenses, $dates), $charts->left($money['income']['rows'], $expenses, $dates, 320)];
            if (isset($money['expenses'])) {
                $compared = $charts->comparedDates($dates);
                $months = $compared === $dates ? $money : $reports->money($userId, $compared, ['income', 'expenses'], $withPersonal);
                $against = [
                    'went' => $charts->went($money['income']['total'], $expenses),
                    'pairs' => $charts->pairs($months['income']['rows'], $months['expenses']['rows'], $compared),
                    'isCompared' => $compared !== $dates,
                ];
            }
        }

        return view('reports.pdf', [
            'dates' => $dates,
            'parts' => $parts,
            'put' => $put,
            'show' => $show,
            'money' => $money,
            'against' => $against,
            'left' => $left,
            'narrow' => $narrow,
            'limits' => in_array(ReportService::LIMITS, $put, true) ? $reports->limits($userId, $dates) : null,
            'back' => route('reports.make', [...$dates->query(), 'put' => $put, 'show' => $show]),
            'filters' => null,
        ]);
    }

    /**
     * The sheet of one list, with the filters that list has now.
     */
    public function list(Request $request, string $list, ReportService $reports, ReportCharts $charts): View
    {
        $parts = $reports->parts();
        abort_unless(isset($parts[$list]), 403);
        $userId = $request->user()->id;
        $dates = DateFilter::fromRequest($request);
        $filters = $reports->filtersOf($list, $userId, $request);
        $section = $reports->listed($list, $userId, $request);
        $left = $narrow = null;
        // With only some of the income "Money left" would say nothing
        if ($list === 'income' && $filters === [] && isset($parts['expenses'])) {
            $expenses = $reports->money($userId, $dates, ['expenses'], false)['expenses']['rows'];
            [$left, $narrow] = [$charts->left($section['rows'], $expenses, $dates), $charts->left($section['rows'], $expenses, $dates, 320)];
        }

        return view('reports.pdf', [
            'dates' => $dates,
            'parts' => $parts,
            'put' => [$list],
            'show' => array_keys(ReportService::SHOWS),
            'money' => [$list => $section],
            'against' => null,
            'left' => $left,
            'narrow' => $narrow,
            'limits' => null,
            'back' => route(ReportService::PAGES[$list], $request->query()),
            'filters' => $filters,
        ]);
    }

    public function exportCsv(Request $request, AccessService $access): StreamedResponse
    {
        $user = $request->user();
        $module = $request->get('module', 'expenses');
        $expenseType = $request->get('expense_type', 'normal');
        if ($module === 'expenses' && $expenseType === 'personal') {
            $module = 'personal_expenses';
        }
        // Without the Reports page a person gets only the lists they may open
        $page = ['expenses' => 'expenses', 'personal_expenses' => 'personal-expenses', 'income' => 'income'][$module] ?? 'reports';
        abort_unless($access->allowsHere('reports.view') || $access->allowsHere($page.'.view'), 403);
        $filter = $request->get('preset', 'this_month');
        [$startDate, $endDate] = $this->resolveDateRange($filter, $request->from_date, $request->to_date);

        $filename = "{$module}_report_{$startDate}_to_{$endDate}.csv";

        $response = new StreamedResponse(function () use ($user, $module, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');

            if ($module === 'expenses') {
                fputcsv($handle, ['ID', 'Date', 'Time', 'Category', 'Description', 'Amount', 'GST', 'Total', 'Payment Method', 'Paid By', 'Notes']);
                $records = Expense::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->whereNull('parent_id')->with('category')->get();
                foreach ($records as $r) {
                    fputcsv($handle, [$r->id, $r->date->toDateString(), $r->time, $r->category?->name ?? 'Other', $r->description, $r->amount, $r->gst_amount, $r->totalAmount(), $r->payment_method, $r->paid_by, $r->notes]);
                }
            } elseif ($module === 'personal_expenses') {
                fputcsv($handle, ['ID', 'Date', 'Time', 'Category', 'Description', 'Amount', 'Payment Method', 'Notes']);
                $records = PersonalExpense::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->with('category')->get();
                foreach ($records as $r) {
                    fputcsv($handle, [$r->id, $r->date->toDateString(), $r->time, $r->category?->name ?? 'Other', $r->description, $r->amount, $r->payment_method, $r->notes]);
                }
            } elseif ($module === 'income') {
                fputcsv($handle, ['ID', 'Date', 'Source', 'Description', 'Amount', 'Payment Method', 'Notes']);
                $records = Income::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->get();
                foreach ($records as $r) {
                    fputcsv($handle, [$r->id, $r->date->toDateString(), $r->source, $r->description, $r->amount, $r->payment_method, $r->notes]);
                }
            } elseif ($module === 'petrol') {
                fputcsv($handle, ['ID', 'Date', 'Amount', 'Litres', 'Price/Litre', 'Odometer', 'Station', 'Payment Method']);
                $records = FuelEntry::where('user_id', $user->id)->whereBetween('date', [$startDate, $endDate])->get();
                foreach ($records as $r) {
                    fputcsv($handle, [$r->id, $r->date->toDateString(), $r->amount, $r->litres, $r->price_per_litre, $r->odometer, $r->petrol_station, $r->payment_method]);
                }
            }

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}\"");

        return $response;
    }

    /**
     * Opened without choices it is this month, with everything but the limits.
     *
     * @return array{0: DateFilter, 1: list<string>, 2: list<string>}
     */
    private function choices(Request $request, ReportService $reports): array
    {
        $isFirst = ! $request->hasAny(['put', 'show']);
        $picked = fn (string $name, array $known): array => array_values(array_intersect(array_keys($known), array_filter((array) $request->input($name), is_string(...))));
        $parts = $reports->parts();
        if (! $request->hasAny(['period', 'from_date', 'to_date'])) {
            $request->merge(['period' => 'month']);
        }

        return [
            DateFilter::fromRequest($request),
            $isFirst ? array_keys(array_diff_key($parts, [ReportService::LIMITS => ''])) : $picked('put', $parts),
            $isFirst ? array_keys(ReportService::SHOWS) : $picked('show', ReportService::SHOWS),
        ];
    }

    private function resolveDateRange(string $preset, ?string $customFrom = null, ?string $customTo = null): array
    {
        $today = Carbon::today();

        return match ($preset) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'yesterday' => [Carbon::yesterday()->toDateString(), Carbon::yesterday()->toDateString()],
            'this_week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'last_week' => [$today->copy()->subWeek()->startOfWeek()->toDateString(), $today->copy()->subWeek()->endOfWeek()->toDateString()],
            'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'last_month' => [$today->copy()->subMonth()->startOfMonth()->toDateString(), $today->copy()->subMonth()->endOfMonth()->toDateString()],
            'custom' => [$customFrom ?? $today->toDateString(), $customTo ?? $today->toDateString()],
            default => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
        };
    }
}
