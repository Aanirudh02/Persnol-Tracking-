<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Support\DateFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The money reports that are saved as PDF. Totals are those of the Finance Hub: an expense in both lists counts
 * once, under Personal, when both are in the report; voluntary and archived ones are left out.
 *
 * @phpstan-type ReportRow array{date: \Carbon\CarbonInterface, name: string, category: string, color: ?string, method: string, amount: float}
 * @phpstan-type Section array{rows: Collection<int, ReportRow>, total: float, note: ?string}
 */
class ReportService
{
    /** What can be put in => [name, the page whose view tick it needs] */
    private const PARTS = [
        'income' => ['Income', 'income'],
        'expenses' => ['Expenses', 'expenses'],
        'personal' => ['Personal expenses', 'personal-expenses'],
    ];

    /** The lists that have their own PDF button */
    public const PAGES = ['income' => 'income.index', 'expenses' => 'expenses.index', 'personal' => 'personal-expenses.index'];

    public const LIMITS = 'limits';

    /** For sources and payment methods, which have no colour of their own; in the order they were first used */
    private const COLORS = ['#257de0', '#f47230', '#00b894', '#8b5cf6', '#d4a106', '#e0457b'];

    private const METHOD_COLORS = ['upi' => '#257de0', 'cash' => '#f47230', 'bank' => '#00b894', 'bank transfer' => '#00b894', 'card' => '#8b5cf6'];

    public const SHOWS = ['charts' => 'Charts and totals', 'tallies' => 'Tallies', 'list' => 'Every entry'];

    public function __construct(private AccessService $access, private FinanceHubService $hub, private SpendingLimitService $limits, private ExpenseListQuery $expenses, private IncomeListQuery $incomes) {}

    /**
     * The reports the signed-in person may make, by name.
     *
     * @return array<string, string>
     */
    public function parts(): array
    {
        $parts = array_map(fn (array $part): string => $part[0], array_filter(self::PARTS, fn (array $part): bool => $this->access->allowsHere($part[1].'.view')));

        return isset($parts['expenses']) || isset($parts['personal']) ? [...$parts, self::LIMITS => 'Limits'] : $parts;
    }

    /**
     * Income, expenses and personal expenses of these days, the earliest first.
     *
     * @param  list<string>  $wanted  which to work out
     * @param  bool  $withPersonal  personal expenses are in the same report
     * @return array<string, Section>
     */
    public function money(int $userId, DateFilter $dates, array $wanted, bool $withPersonal): array
    {
        $from = CarbonImmutable::parse($dates->from ?? '1970-01-01');
        $to = CarbonImmutable::parse($dates->to ?? '2999-12-31');
        $sections = [];
        if (in_array('income', $wanted, true)) {
            $sections['income'] = $this->income($userId, $dates);
        }
        if (in_array('expenses', $wanted, true)) {
            $rows = $this->hub->entries($userId, 'normal', $from, $to);
            $note = null;
            if ($withPersonal) {
                $normal = $rows;
                $rows = $this->hub->entries($userId, 'all', $from, $to)->where('book', 'normal');
                $moved = $normal->count() - $rows->count();
                $note = $moved === 0 ? null : self::entries($moved).' of '.self::rupees($normal->sum('amount') - $rows->sum('amount')).' '.($moved === 1 ? 'is' : 'are').' also in Personal expenses and counted there.';
            }
            $sections['expenses'] = $this->section($rows, $note);
        }
        if (in_array('personal', $wanted, true)) {
            $sections['personal'] = $this->section($this->hub->entries($userId, 'personal', $from, $to));
        }

        return $sections;
    }

    /**
     * The entries of the Income, Expenses or Personal expenses list as it is filtered. What the Finance Hub does not
     * count is left out and named in the note, unless the list shows only that: the Archived tab, or voluntary ones.
     *
     * @param  string  $list  a key of PARTS
     * @return Section
     */
    public function listed(string $list, int $userId, Request $request): array
    {
        if ($list === 'income') {
            $found = $this->incomes->shown($userId, $request);
            $counted = $found->reject(fn (Income $income): bool => (bool) $income->category?->is_archived);

            return $this->incomeSection($userId, $counted, $this->leftOut($found->count() - $counted->count(), $found->sum('amount') - $counted->sum('amount'), ['in an archived category']));
        }

        $isPersonal = $list === 'personal';
        $query = $this->expenses->for($isPersonal ? 'personal' : 'normal', $userId, $request);
        $query->inCategory($request->input('category_id'));
        $found = $query->with($isPersonal ? ['category.parent', 'payers', 'moneyBacks'] : ['category.parent', 'moneyBacks'])->orderBy('date')->orderBy('id')->get()->toBase();
        [$isArchive, $isVoluntary] = [$request->input('status') === 'archived', $request->boolean('voluntary_only')];
        $withSettled = $request->boolean('include_closed') || $request->input('closure') === 'closed';
        $reason = fn (Expense|PersonalExpense $expense): ?string => match (true) {
            ! $isPersonal && $expense->parent_id !== null => 'part of another expense',
            $isArchive => null,
            ! $isVoluntary && $expense->is_voluntary => 'voluntary',
            (bool) $expense->category?->is_archived => 'in an archived category',
            ! $withSettled && $expense->is_closed => 'settled',
            default => null,
        };
        [$counted, $others] = $found->partition(fn (Expense|PersonalExpense $expense): bool => $reason($expense) === null);

        return $this->section($this->hub->rowsOf($counted, $isPersonal ? 'personal' : 'normal'), $this->leftOut(
            $others->count(), (float) $others->sum(fn (Expense|PersonalExpense $expense): float => $expense->netAmount()), $others->map($reason)->unique()->values()->all(),
        ));
    }

    /**
     * The filters of a list in words, without its dates: "Category: Food", "Search: lunch".
     *
     * @return list<string>
     */
    public function filtersOf(string $list, int $userId, Request $request): array
    {
        $words = [];
        if ($list === 'income') {
            ['by' => $by, 'tab' => $tab] = $this->incomes->tab($request);
            $words = ['Source' => $request->input('source'), 'Payment method' => $request->input('payment_method'), ($by === 'source' ? 'Source ' : 'Payment method ') => $tab === null ? null : Str::title($tab), 'Only' => $this->incomes->status($request)];
        } else {
            $categories = $list === 'personal' ? PersonalExpenseCategory::class : ExpenseCategory::class;
            $categoryId = $request->input('category_id');
            $words = [
                'Only' => implode(', ', array_filter([
                    $request->input('status') === 'archived' ? 'archived' : null,
                    $request->boolean('voluntary_only') ? 'voluntary' : null,
                    $list === 'expenses' && $request->boolean('unlogged_only') ? 'unlogged' : null,
                    $list === 'expenses' ? ['open' => 'open', 'closed' => 'settled'][(string) $request->string('closure')] ?? null : null,
                ])),
                'Category' => match (true) {
                    blank($categoryId) => null,
                    $categoryId === CategoryTabsService::NO_CATEGORY => 'No category',
                    default => $categories::query()->with('parent')->where(fn (Builder $query): Builder => $query->whereNull('user_id')->orWhere('user_id', $userId))->find((int) $categoryId)?->label ?? 'Unknown',
                },
                'Payment method' => $request->input('payment_method'),
                ...($list === 'personal' ? ['Done by' => $request->input('done_by'), 'Done to' => $request->input('done_to')] : []),
            ];
        }
        $words['Search'] = $request->input('search');

        return collect($words)->filter(fn (mixed $value): bool => is_string($value) && trim($value) !== '')->map(fn (string $value, string $name): string => trim($name).': '.trim($value))->values()->all();
    }

    /**
     * @return Collection<int, array{book: string, label: string, name: string, limit: ?float, spent: float, left: ?float, over: int}>
     */
    public function limits(int $userId, DateFilter $dates): Collection
    {
        $parts = $this->parts();

        return collect(['normal' => 'expenses', 'personal' => 'personal'])
            ->filter(fn (string $part): bool => isset($parts[$part]))
            ->keys()
            ->flatMap(fn (string $book): Collection => $this->limits->between($userId, $book, $dates->from, $dates->to));
    }

    /**
     * "1 entry", "12 entries".
     */
    public static function entries(int $count): string
    {
        return number_format($count).' '.($count === 1 ? 'entry' : 'entries');
    }

    /**
     * "₹1,150", with paise only when there are any.
     */
    public static function rupees(float $amount): string
    {
        $amount = round($amount, 2);

        return ($amount < 0 ? '−' : '').'₹'.number_format(abs($amount), fmod($amount, 1.0) === 0.0 ? 0 : 2);
    }

    /**
     * Like the Finance Hub: the whole amount, without income of an archived category.
     *
     * @return Section
     */
    private function income(int $userId, DateFilter $dates): array
    {
        $incomes = $dates->apply(Income::query()->where('user_id', $userId))
            ->whereDoesntHave('category', fn (Builder $category): Builder => $category->where('is_archived', true))
            ->with('moneyBacks')
            ->withSum('tallies as tallied_sum', 'allocated_amount')
            ->get()
            ->toBase();

        return $this->incomeSection($userId, $incomes);
    }

    /**
     * @param  Collection<int, Income>  $incomes
     * @return Section
     */
    private function incomeSection(int $userId, Collection $incomes, ?string $note = null): array
    {
        [$sourceColors, $methodColors] = [$this->colors($userId, 'source', []), $this->colors($userId, 'payment_method', self::METHOD_COLORS)];
        $givenBack = (float) $incomes->sum(fn (Income $income): float => $income->givenBackTotal());
        $notes = array_filter([$note, $givenBack > 0 ? self::rupees($givenBack).' of it was given back. It is not taken off here.' : null]);

        return $this->section($incomes->map(fn (Income $income): array => [
            'date' => $income->date,
            'name' => $income->description ?: ($income->source ?: 'Income'),
            'category' => trim((string) $income->source) ?: 'Not set',
            'color' => $sourceColors[mb_strtolower(trim((string) $income->source))] ?? null,
            'methodColor' => $methodColors[mb_strtolower(trim((string) $income->payment_method))] ?? null,
            'method' => trim((string) $income->payment_method) ?: 'Not set',
            'amount' => (float) $income->amount,
            'tallied' => round($income->talliedAmount(), 2),
            'left' => round($income->untalliedAmount(), 2),
        ]), $notes === [] ? null : implode(' ', $notes));
    }

    /**
     * @param  list<string>  $reasons
     */
    private function leftOut(int $count, float $amount, array $reasons): ?string
    {
        return $count === 0 ? null : self::entries($count).' of '.self::rupees($amount).' in the list '.($count === 1 ? 'is' : 'are').' not counted: '.implode(', or ', $reasons).'.';
    }

    /**
     * The same colour in every report, whatever the dates. "Other", and what comes after the last colour, is grey.
     *
     * @param  array<string, string>  $fixed
     * @return array<string, string>
     */
    private function colors(int $userId, string $column, array $fixed): array
    {
        $names = Income::query()->where('user_id', $userId)->whereNotNull($column)->orderBy('id')->pluck($column)
            ->map(fn (string $name): string => mb_strtolower(trim($name)))->unique()
            ->reject(fn (string $name): bool => in_array($name, ['', 'other'], true) || isset($fixed[$name]))->values()->all();
        $free = array_values(array_diff(self::COLORS, $fixed));
        $count = min(count($names), count($free));

        return $fixed + array_combine(array_slice($names, 0, $count), array_slice($free, 0, $count));
    }

    /**
     * @param  Collection<int, ReportRow>  $rows
     * @return Section
     */
    private function section(Collection $rows, ?string $note = null): array
    {
        $back = (float) $rows->sum('back');
        if ($back > 0) {
            $note = trim($note.' '.self::rupees($back).' back is already taken off.');
        }

        return [
            'rows' => $rows->sortBy(fn (array $row): string => $row['date']->toDateString())->values(),
            'total' => round((float) $rows->sum('amount'), 2),
            'note' => $note,
        ];
    }
}
