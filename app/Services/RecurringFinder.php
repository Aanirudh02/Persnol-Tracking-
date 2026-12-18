<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use Illuminate\Support\Collection;

/**
 * Finds entries that repeat, and changes in the ones already tracked. Plain rules on dates and
 * descriptions, with every limit in config/recurring.php. It only suggests; the user decides.
 *
 * @phpstan-import-type Entry from RecurringEntries
 *
 * @phpstan-type Guess array{timing: RecurringTiming, gap: int, times: int} gap 0: no fixed time
 * @phpstan-type Found array{name: string, category_id: ?int, key: string, keys: array<int, string>, names: array<int, string>, entries: Collection<int, Entry>, last: Entry, guess: Guess}
 *                                                                 category_id: only when the whole category repeats
 */
class RecurringFinder
{
    /**
     * How often these entries repeat, or null when there are too few or the gaps jump around.
     *
     * @param  Collection<int, Entry>  $entries  oldest first
     * @return Guess|null
     */
    public function guess(Collection $entries): ?array
    {
        $gaps = $this->gaps($entries);
        if ($gaps === []) {
            return null;
        }

        $middle = (float) collect($gaps)->median();
        $gap = max(1, (int) round($middle));
        [$timing, $needed] = $this->timingOf($gap);

        if ($this->isMonthlyWithMissedMonths($gaps)) {
            return count($gaps) < 2 ? null : ['timing' => new RecurringTiming(1, 'month'), 'gap' => $gap, 'times' => $entries->count()];
        }
        if (count($gaps) + 1 < $needed || $this->isBrokenUp($gaps, $middle) || ($timing->value() !== '1 day' && ! $this->isRegular($gaps, $middle))) {
            return null;
        }

        return ['timing' => $timing, 'gap' => $gap, 'times' => $entries->count()];
    }

    /**
     * Items that repeat and are not tracked or refused, the latest first: first the same description, then
     * the same thing written a little differently, then everything else in one category.
     *
     * @param  Collection<int, Entry>  $entries  entries that belong to no item, oldest first
     * @return Collection<int, Found>
     */
    public function found(int $userId, string $book, Collection $entries): Collection
    {
        $refused = RecurringMark::query()
            ->where(['user_id' => $userId, 'book' => $book, 'status' => RecurringMark::REFUSED])
            ->with(['expenseCategory.mergedInto', 'personalCategory.mergedInto'])
            ->get();
        $refusedKeys = $refused->flatMap(fn (RecurringMark $mark): array => $mark->keys())->flip();
        $refusedCategories = $refused->where('match', RecurringMark::CATEGORY)->map(fn (RecurringMark $mark): ?int => $mark->bookCategory()?->id)->filter()->values()->all();

        $left = $entries->reject(fn (array $entry): bool => $refusedKeys->has($entry['key']));
        $byKey = $left->where('key', '!=', '')->groupBy('key');

        // Daily things are often written in many ways, so those go with the ones written differently
        $same = $byKey->map(fn (Collection $group): ?array => $this->repeating($group))
            ->filter(fn (?array $item): bool => $item !== null && $item['guess']['timing']->isFixed() && ! $item['guess']['timing']->isCounted());
        $others = $byKey->diffKeys($same);
        foreach ($same as $key => $item) {
            $typos = $others->filter(fn (Collection $group, string|int $other): bool => $this->isTypo((string) $key, (string) $other));
            if ($typos->isNotEmpty()) {
                $same[$key] = $this->repeating($this->together([$byKey[$key], ...$typos->all()])) ?? $item;
                $others = $same[$key] === $item ? $others : $others->diffKeys($typos);
            }
        }

        $found = $same->values();
        foreach ($this->clusters($others) as $groups) {
            $item = $this->repeating($this->together($groups), orOften: true);
            $found = $found->concat($item !== null ? [$item] : collect($groups)
                ->groupBy(fn (Collection $group, string|int $key): string => $this->wordsOf((string) $key), preserveKeys: true)
                ->map(fn (Collection $group): ?array => $this->repeating($this->together($group->all()), orOften: true))
                ->filter()
                ->values());
        }

        if ($book !== 'income') {
            $foundIds = $found->flatMap(fn (array $item): Collection => $item['entries']->pluck('id'))->flip();
            $found = $found->concat($this->foundCategories($book, $left->reject(fn (array $entry): bool => $foundIds->has($entry['id']) || in_array($entry['category_id'], $refusedCategories, true))));
        }

        return $found->sortByDesc(fn (array $item): string => $item['last']['date']->toDateString())->values();
    }

    /**
     * The new timing of a tracked item when its last entries come at another gap, unless the user
     * already said no to that timing.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Guess|null
     */
    public function timingChange(RecurringMark $mark, Collection $entries): ?array
    {
        $timing = $mark->timing();
        $gaps = array_slice($this->gaps($entries), -(int) config('recurring.recent_gaps'));
        if ($mark->match !== RecurringMark::ITEM || ! $timing->isFixed() || count($gaps) < (int) config('recurring.recent_gaps')) {
            return null;
        }

        $gap = max(1, (int) round((float) collect($gaps)->median()));
        [$now] = $this->timingOf($gap);
        $slack = $timing->days() * (float) config('recurring.timing_slack');
        $fits = $timing->value() === $now->value() || abs($gap - $timing->days()) <= $slack;

        if ($fits || $now->value() === $mark->timing_refused || ! $this->isRegular($gaps, (float) $gap)) {
            return null;
        }

        return ['timing' => $now, 'gap' => $gap, 'times' => count($gaps) + 1];
    }

    /**
     * Entries that may be the same item written a little differently. Asked once: yes and no are both kept.
     *
     * @param  Collection<int, RecurringMark>  $marks
     * @param  Collection<int, Entry>  $entries  entries that belong to no item, oldest first
     * @return Collection<int, array{mark: RecurringMark, key: string, last: Entry, times: int}>
     */
    public function sameItem(Collection $marks, Collection $entries): Collection
    {
        $items = $marks->where('match', RecurringMark::ITEM);

        return $entries->where('key', '!=', '')->groupBy('key')
            ->map(function (Collection $group, string|int $key) use ($items): ?array {
                $mark = $items->first(fn (RecurringMark $mark): bool => ! in_array((string) $key, $mark->refused_keys ?? [], true)
                    && collect($mark->keys())->contains(fn (string $known): bool => $this->isAlike($known, (string) $key)));

                return $mark === null ? null : ['mark' => $mark, 'key' => (string) $key, 'last' => $group->last(), 'times' => $group->count()];
            })
            ->filter()
            ->sortByDesc(fn (array $question): string => $question['last']['date']->toDateString())
            ->take((int) config('recurring.same_item_questions'))
            ->values();
    }

    /**
     * Categories whose other entries repeat, whatever their descriptions say. Categories that hold all kinds
     * of things (config recurring.broad_categories) are not looked at.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Collection<int, Found>
     */
    private function foundCategories(string $book, Collection $entries): Collection
    {
        $groups = $entries->whereNotNull('category_id')->groupBy('category_id');
        $categories = ($book === 'personal' ? PersonalExpenseCategory::class : ExpenseCategory::class)::query()->whereKey($groups->keys()->all())->get()->keyBy('id');

        return $groups
            ->map(function (Collection $group, int $categoryId) use ($categories): ?array {
                $category = $categories->get($categoryId);
                if ($category === null || $category->is_archived || in_array(mb_strtolower(trim($category->name)), config('recurring.broad_categories'), true)) {
                    return null;
                }
                // With only a few entries the amounts have to be alike too, or it is chance
                $amounts = $group->pluck('amount');
                $isFew = $group->unique(fn (array $entry): string => $entry['date']->toDateString())->count() < (int) config('recurring.often_entries');
                if ($isFew && $amounts->max() - $amounts->min() > $amounts->median() * (float) config('recurring.category_steady_within')) {
                    return null;
                }
                $item = $this->repeating($group, orOften: true);

                return $item === null ? null : [...$item, 'name' => $category->name, 'category_id' => $categoryId];
            })
            ->filter()
            ->values();
    }

    /**
     * These entries as one suggestion, or null when they do not repeat or are over.
     *
     * @param  Collection<int, Entry>  $entries  oldest first
     * @return Found|null
     */
    private function repeating(Collection $entries, bool $orOften = false): ?array
    {
        // Mostly copies of personal expenses: it is suggested under Family recurring
        if ($entries->where('copy', true)->count() > $entries->count() / 2) {
            return null;
        }

        $guess = $this->guess($entries) ?? ($orOften ? $this->often($entries) : null);
        if ($guess === null || $this->isOver($entries, $guess)) {
            return null;
        }

        return [
            'name' => RecurringEntries::itemName($this->usualDescription($entries)),
            'category_id' => null,
            'key' => $entries->last()['key'],
            'keys' => $entries->pluck('key')->unique()->values()->all(),
            'names' => $entries->reverse()->unique('key')->pluck('description')->filter()->values()->all(),
            'entries' => $entries->values(),
            'last' => $entries->last(),
            'guess' => $guess,
        ];
    }

    /**
     * Comes again and again lately, but the gaps jump around: no fixed time.
     *
     * @param  Collection<int, Entry>  $entries
     * @return Guess|null
     */
    private function often(Collection $entries): ?array
    {
        $since = today()->subDays((int) config('recurring.often_days'));
        $days = $entries->filter(fn (array $entry): bool => $entry['date']->gte($since))->unique(fn (array $entry): string => $entry['date']->toDateString())->count();

        return $days < (int) config('recurring.often_entries') ? null : ['timing' => new RecurringTiming, 'gap' => 0, 'times' => $entries->count()];
    }

    /**
     * Descriptions that are the same thing written differently, each with its entries.
     *
     * @param  Collection<string, Collection<int, Entry>>  $byKey
     * @return array<int, array<string, Collection<int, Entry>>>
     */
    private function clusters(Collection $byKey): array
    {
        $clusters = [];
        foreach ($byKey->sortByDesc(fn (Collection $group): int => $group->count()) as $key => $group) {
            foreach ($clusters as $index => $members) {
                foreach (array_keys($members) as $member) {
                    if ($this->isSameWriting($this->wordsOf((string) $member), $this->wordsOf((string) $key))) {
                        $clusters[$index][$key] = $group;

                        continue 3;
                    }
                }
            }
            $clusters[] = [$key => $group];
        }

        return $clusters;
    }

    /**
     * @param  array<int|string, Collection<int, Entry>>  $groups
     * @return Collection<int, Entry> oldest first
     */
    private function together(array $groups): Collection
    {
        return collect($groups)->flatten(1)->sortBy(fn (array $entry): string => $entry['date']->toDateString().sprintf('%012d', $entry['id']))->values();
    }

    /**
     * Nothing came for several turns: no use in suggesting it now.
     *
     * @param  Collection<int, Entry>  $entries
     * @param  Guess  $guess
     */
    private function isOver(Collection $entries, array $guess): bool
    {
        $days = max((int) config('recurring.current_days'), $guess['gap'] * (int) config('recurring.current_turns'));

        return $entries->last()['date']->lt(today()->subDays($days));
    }

    /**
     * @return array{0: RecurringTiming, 1: int} the timing of a gap in days, and how many entries it needs
     */
    private function timingOf(int $gap): array
    {
        foreach (config('recurring.timings') as $row) {
            if ($gap >= $row['from'] && $gap <= $row['to']) {
                return [RecurringTiming::parse($row['timing']), (int) $row['entries']];
            }
        }

        return [new RecurringTiming(min($gap, 999), 'day'), (int) config('recurring.other_gap_entries')];
    }

    /**
     * Days between one entry and the next; several on one day count once.
     *
     * @param  Collection<int, Entry>  $entries
     * @return array<int, int>
     */
    private function gaps(Collection $entries): array
    {
        $days = $entries->map(fn (array $entry): string => $entry['date']->toDateString())->unique()->sort()->values();

        return $days->skip(1)->values()
            ->map(fn (string $day, int $index): int => (int) round((strtotime($day.' UTC') - strtotime($days[$index].' UTC')) / 86400))
            ->all();
    }

    /**
     * @param  array<int, int>  $gaps
     */
    private function isRegular(array $gaps, float $middle): bool
    {
        $near = array_filter($gaps, fn (int $gap): bool => abs($gap - $middle) <= $middle * (float) config('recurring.regular_within'));

        return count($near) >= count($gaps) * (float) config('recurring.regular_share');
    }

    /**
     * One month between some entries and two or three between the others: a month was left out.
     *
     * @param  array<int, int>  $gaps
     */
    private function isMonthlyWithMissedMonths(array $gaps): bool
    {
        $months = array_map(fn (int $gap): int => (int) round($gap / RecurringTiming::UNITS['month']), $gaps);
        $fits = collect($gaps)->every(fn (int $gap, int $index): bool => $months[$index] >= 1 && $months[$index] <= 3 && $gap >= 26 * $months[$index] && $gap <= 35 * $months[$index]);

        return $fits && min($months) === 1 && max($months) > 1 && collect($months)->median() < 2;
    }

    /**
     * Short gaps with long breaks between them: not really daily or weekly.
     *
     * @param  array<int, int>  $gaps
     */
    private function isBrokenUp(array $gaps, float $middle): bool
    {
        return $middle < 10 && array_sum($gaps) / count($gaps) > max($middle, 4) * (float) config('recurring.short_gap_breaks');
    }

    /**
     * The description used most; of those used as often, the latest.
     *
     * @param  Collection<int, Entry>  $entries
     */
    private function usualDescription(Collection $entries): string
    {
        $groups = $entries->where('key', '!=', '')->groupBy('key');
        $most = $groups->max(fn (Collection $group): int => $group->count());

        return $groups->filter(fn (Collection $group): bool => $group->count() === $most)
            ->sortBy(fn (Collection $group): string => $group->last()['date']->toDateString())
            ->last()?->last()['description'] ?? '';
    }

    private function withoutNumbers(string $key): string
    {
        return trim((string) preg_replace(['/\p{N}+/u', '/\s+/u'], ['', ' '], $key));
    }

    /**
     * The words that say what it is. "Airtel recharge 279" goes without its number; "LIC 5512" keeps it.
     */
    private function wordsOf(string $key): string
    {
        $words = $this->withoutNumbers($key);

        return str_contains($words, ' ') ? $words : $key;
    }

    private function isAlike(string $known, string $other): bool
    {
        $known = $this->withoutNumbers($known);
        $other = $this->withoutNumbers($other);
        if ($known === '' || $other === '') {
            return false;
        }
        if ($this->isSameWriting($known, $other)) {
            return true;
        }

        similar_text($known, $other, $percent);

        return min(mb_strlen($known), mb_strlen($other)) >= 6 && $percent >= (float) config('recurring.same_item_percent');
    }

    /**
     * The same words in the same order, with spelling mistakes only: "Sptofiy recharge". Numbers must be equal.
     */
    private function isTypo(string $known, string $other): bool
    {
        $known = explode(' ', $known);
        $other = explode(' ', $other);

        return count($known) === count($other) && collect($known)->every(fn (string $word, int $index): bool => $this->isSameWord($word, $other[$index]));
    }

    /**
     * Spelling mistakes, another order, one more word ("Coffee meet break"), or more words after the same
     * start ("Coffee break, Surya Bakery"). Single words are too short for the last two.
     */
    private function isSameWriting(string $known, string $other): bool
    {
        if ($known === $other || $this->isTypo($known, $other)) {
            return true;
        }

        $words = [explode(' ', $known), explode(' ', $other)];
        usort($words, fn (array $a, array $b): int => count($a) <=> count($b));
        [$short, $long] = $words;
        if (count($short) < 2) {
            return false;
        }
        if ($this->isTypo(implode(' ', $short), implode(' ', array_slice($long, 0, count($short))))) {
            return true;
        }

        return count($long) <= count($short) + 1 && $this->hasWords($short, $long);
    }

    /**
     * @param  array<int, string>  $short
     * @param  array<int, string>  $long
     */
    private function hasWords(array $short, array $long): bool
    {
        foreach ($short as $word) {
            $at = array_find_key($long, fn (string $other): bool => $this->isSameWord($word, $other));
            if ($at === null) {
                return false;
            }
            unset($long[$at]);
        }

        return true;
    }

    /**
     * Equal, or one spelling mistake, mixed-up letters or a missing end in a longer word.
     */
    private function isSameWord(string $one, string $two): bool
    {
        if ($one === $two) {
            return true;
        }
        if (min(mb_strlen($one), mb_strlen($two)) < 4 || mb_substr($one, 0, 1) !== mb_substr($two, 0, 1) || preg_match('/\p{N}/u', $one.$two) === 1) {
            return false;
        }

        $letters = [mb_str_split($one), mb_str_split($two)];
        sort($letters[0]);
        sort($letters[1]);
        $isCutShort = abs(mb_strlen($one) - mb_strlen($two)) <= 2 && (str_starts_with($one, $two) || str_starts_with($two, $one));

        return $letters[0] === $letters[1] || $isCutShort || (min(mb_strlen($one), mb_strlen($two)) >= 5 && levenshtein($one, $two) <= 1);
    }
}
