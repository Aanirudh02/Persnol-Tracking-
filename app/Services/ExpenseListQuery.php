<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\PersonalExpense;
use App\Models\PersonalExpensePayer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The filters of the Expenses and Personal expenses lists. The pages and "Select all N results"
 * use the same query, so a bulk action reaches exactly what the list shows.
 *
 * The category filter is left to the caller (inCategory): the category tabs count before it.
 */
class ExpenseListQuery
{
    /**
     * @return Builder<Expense>|Builder<PersonalExpense>
     */
    public function for(string $type, int $userId, Request $request): Builder
    {
        return $type === 'personal' ? $this->personal($userId, $request) : $this->normal($userId, $request);
    }

    /**
     * @return Builder<Expense>
     */
    public function normal(int $userId, Request $request): Builder
    {
        $query = Expense::query()->where('user_id', $userId);
        $this->inTab($query, (string) $request->input('status', 'active'));
        $this->inPeriod($query, 'normal', $request);

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->string('payment_method'));
        }
        if ($request->boolean('voluntary_only')) {
            $query->where('is_voluntary', true);
        }
        $query->describedAs($request->input('search'));
        $this->closureFilters($query, $request);

        return $query;
    }

    /**
     * @return Builder<PersonalExpense>
     */
    public function personal(int $userId, Request $request): Builder
    {
        $query = PersonalExpense::query()->where('user_id', $userId);
        $this->inTab($query, (string) $request->input('status', 'active'));
        $this->inPeriod($query, 'personal', $request);
        $query->describedAs($request->input('search'));

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->string('payment_method'));
        }

        if ($request->filled('done_by')) {
            $doneBy = (string) $request->string('done_by')->trim();
            if (strcasecmp($doneBy, 'me') === 0) {
                $query->where(function ($q) use ($doneBy) {
                    $q->where('done_by', 'like', "%{$doneBy}%")
                        ->orWhereNull('done_by')
                        ->orWhere('done_by', '')
                        ->orWhereHas('payers', fn ($payer) => $payer->where('name', PersonalExpensePayer::ME));
                });
            } else {
                $query->where(fn ($q) => $q->where('done_by', 'like', "%{$doneBy}%")->orWhereHas('payers', fn ($payer) => $payer->where('name', 'like', "%{$doneBy}%")));
            }
        }

        if ($request->filled('done_to')) {
            $doneTo = (string) $request->string('done_to')->trim();
            if (strcasecmp($doneTo, 'me') === 0 || strcasecmp($doneTo, 'self') === 0) {
                $query->where(function ($q) use ($doneTo) {
                    $q->where('done_to', 'like', "%{$doneTo}%")
                        ->orWhere('done_to', 'like', '%Self%')
                        ->orWhereNull('done_to')
                        ->orWhere('done_to', '');
                });
            } else {
                $query->where('done_to', 'like', "%{$doneTo}%");
            }
        }

        if ($request->boolean('voluntary_only')) {
            $query->where('is_voluntary', true);
        }

        return $query;
    }

    /**
     * Narrow to a tab: "archived" holds archived and deleted rows, "active" everything else.
     *
     * @param  Builder<Expense>|Builder<PersonalExpense>  $query
     */
    public function inTab(Builder $query, string $status): void
    {
        if ($status === 'archived') {
            $query->withTrashed()->where(fn ($q) => $q->where('is_archived', true)->orWhereNotNull($q->getModel()->getQualifiedDeletedAtColumn()));

            return;
        }

        $query->where(fn ($q) => $q->whereNull('is_archived')->orWhere('is_archived', false));
    }

    /**
     * The "Unlogged" and "Open / Settled" views of the Expenses page.
     *
     * @param  Builder<Expense>  $query
     */
    public function closureFilters(Builder $query, Request $request): void
    {
        if ($request->boolean('unlogged_only')) {
            $query->where('is_unlogged', true);
        }

        match ($request->input('closure')) {
            'open' => $query->where('is_closed', false),
            'closed' => $query->where('is_closed', true),
            default => null,
        };
    }

    /**
     * The first and last day of the chosen period; null where it is open.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function dates(string $type, Request $request): array
    {
        $period = $this->period($type, $request);
        $start = $request->input('from_date');
        $end = $request->input('to_date');
        $month = $request->input('month');
        $today = Carbon::today();

        if ($month) {
            $m = Carbon::parse($month.'-01');

            return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        }

        return match (true) {
            $period === 'day', $period === 'today' && $type === 'normal' => [$today->toDateString(), $today->toDateString()],
            $period === 'week' => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            $period === 'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            $period === 'year' => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            $period === 'custom' && $type === 'normal' => [$start ?: $today->copy()->startOfMonth()->toDateString(), $end ?: $today->toDateString()],
            default => [$start ?: null, $end ?: null],
        };
    }

    public function period(string $type, Request $request): string
    {
        $period = (string) $request->input('period', 'all');

        if ($request->input('month') && ($period === 'all' || $period === 'month')) {
            return 'month';
        }

        if ($type === 'personal' && $period === 'all' && ($request->input('from_date') || $request->input('to_date'))) {
            return 'custom';
        }

        return $period;
    }

    /**
     * @param  Builder<Expense>|Builder<PersonalExpense>  $query
     */
    private function inPeriod(Builder $query, string $type, Request $request): void
    {
        [$start, $end] = $this->dates($type, $request);

        if ($start && $end) {
            $query->whereBetween('date', [$start, $end]);
        } elseif ($start) {
            $query->where('date', '>=', $start);
        } elseif ($end) {
            $query->where('date', '<=', $end);
        }
    }
}
