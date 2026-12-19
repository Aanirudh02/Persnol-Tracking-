<?php

namespace App\Services;

use App\Models\Income;
use App\Support\DateFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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

    public const LIMITS = 'limits';

    /** For sources and payment methods, which have no colour of their own; in the order they were first used */
    private const COLORS = ['#257de0', '#f47230', '#00b894', '#8b5cf6', '#d4a106', '#e0457b'];

    private const METHOD_COLORS = ['upi' => '#257de0', 'cash' => '#f47230', 'bank' => '#00b894', 'bank transfer' => '#00b894', 'card' => '#8b5cf6'];

    public const SHOWS = ['charts' => 'Charts and totals', 'tallies' => 'Tallies', 'list' => 'Every entry'];

    public function __construct(private AccessService $access, private FinanceHubService $hub, private SpendingLimitService $limits) {}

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
        [$sourceColors, $methodColors] = [$this->colors($userId, 'source', []), $this->colors($userId, 'payment_method', self::METHOD_COLORS)];
        $givenBack = (float) $incomes->sum(fn (Income $income): float => $income->givenBackTotal());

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
        ]), $givenBack > 0 ? self::rupees($givenBack).' of it was given back. It is not taken off here.' : null);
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
        return [
            'rows' => $rows->sortBy(fn (array $row): string => $row['date']->toDateString())->values(),
            'total' => round((float) $rows->sum('amount'), 2),
            'note' => $note,
        ];
    }
}
