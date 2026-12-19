<?php

namespace App\Services;

use App\Models\Income;
use App\Support\DateFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The filters of the Income list. The page and its PDF use the same ones, so the PDF has exactly what the list shows.
 */
class IncomeListQuery
{
    public function __construct(private IncomeCloseOutService $closeOut) {}

    /**
     * @return array{search: string, source: string, payment_method: string}
     */
    public function filters(Request $request): array
    {
        return array_map(fn (string $name): string => trim((string) $request->string($name)), ['search' => 'search', 'source' => 'source', 'payment_method' => 'payment_method']);
    }

    /**
     * "open", "closed" or null for both.
     */
    public function status(Request $request): ?string
    {
        return in_array($request->input('status'), [IncomeCloseOutService::STATE_OPEN, IncomeCloseOutService::STATE_CLOSED], true) ? $request->input('status') : null;
    }

    /**
     * The tabs go by payment method or by source; null is the tab All.
     *
     * @return array{by: 'method'|'source', tab: ?string}
     */
    public function tab(Request $request): array
    {
        $tab = $request->input('tab');

        return ['by' => $request->input('by') === 'source' ? 'source' : 'method', 'tab' => is_string($tab) && $tab !== '' ? $tab : null];
    }

    /**
     * The filter box only: the tabs and Open / Closed are counted from this.
     *
     * @return Builder<Income>
     */
    public function boxed(int $userId, Request $request): Builder
    {
        $query = DateFilter::fromRequest($request)->apply(Income::query()->where('user_id', $userId));
        $filters = $this->filters($request);
        if ($filters['search'] !== '') {
            $query->where(fn (Builder $query) => $query
                ->whereLike('description', "%{$filters['search']}%")
                ->orWhereLike('source', "%{$filters['search']}%")
                ->orWhereLike('payment_method', "%{$filters['search']}%")
                ->orWhereLike('notes', "%{$filters['search']}%"));
        }
        foreach (['source', 'payment_method'] as $column) {
            if ($filters[$column] !== '') {
                $query->whereRaw("LOWER(TRIM({$column})) = ?", [mb_strtolower($filters[$column])]);
            }
        }

        return $query;
    }

    /**
     * Every income of the list as it is shown, with the tab and Open / Closed.
     *
     * @return Collection<int, Income>
     */
    public function shown(int $userId, Request $request): Collection
    {
        ['by' => $by, 'tab' => $tab] = $this->tab($request);
        [$status, $periodDays] = [$this->status($request), $this->closeOut->periodDays()];

        return $this->boxed($userId, $request)->with(['moneyBacks', 'category'])->withSum('tallies as tallied_sum', 'allocated_amount')->get()->toBase()
            ->filter(fn (Income $income): bool => $tab === null || $this->tabKeyOf($income, $by) === $tab)
            ->filter(fn (Income $income): bool => $status === null || $this->closeOut->stateOf($income, $periodDays)['state'] === $status)
            ->values();
    }

    /**
     * "Cash" and "cash " are the same tab.
     */
    public function tabKeyOf(Income $income, string $by): string
    {
        return mb_strtolower(trim((string) ($by === 'source' ? $income->source : $income->payment_method))) ?: 'not set';
    }
}
