<?php

namespace App\Services;

use App\Models\RecurringMark;
use Illuminate\Support\Collection;

/**
 * Finds entries that repeat, and changes in the ones already tracked. Plain rules on dates and
 * descriptions, with every limit in config/recurring.php. It only suggests; the user decides.
 *
 * @phpstan-import-type Entry from RecurringEntries
 *
 * @phpstan-type Guess array{timing: RecurringTiming, gap: int, times: int}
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

        if (count($gaps) + 1 < $needed || ($timing->value() !== '1 day' && ! $this->isRegular($gaps, $middle))) {
            return null;
        }

        return ['timing' => $timing, 'gap' => $gap, 'times' => $entries->count()];
    }

    /**
     * Items that repeat and are not tracked or refused, the latest first.
     *
     * @param  Collection<int, Entry>  $entries  entries that belong to no item, oldest first
     * @return Collection<int, array{key: string, keys: array<int, string>, names: array<int, string>, entries: Collection<int, Entry>, last: Entry, guess: Guess}>
     */
    public function found(int $userId, string $book, Collection $entries): Collection
    {
        $refused = RecurringMark::query()
            ->where(['user_id' => $userId, 'book' => $book, 'status' => RecurringMark::REFUSED])
            ->get()
            ->flatMap(fn (RecurringMark $mark): array => $mark->keys())
            ->flip();

        $left = $entries->reject(fn (array $entry): bool => $entry['key'] === '' || $refused->has($entry['key']));
        $found = $this->repeating($left->groupBy('key'));

        // "Airtel recharge 279" and "Airtel recharge 299": the same words with another number
        $known = $found->flatMap(fn (array $item): array => $item['keys'])->flip();
        $similar = $this->repeating($left
            ->reject(fn (array $entry): bool => $known->has($entry['key']) || ! str_contains($this->withoutNumbers($entry['key']), ' '))
            ->groupBy(fn (array $entry): string => $this->withoutNumbers($entry['key'])));

        return $found->concat($similar)->sortByDesc(fn (array $item): string => $item['last']['date']->toDateString())->values();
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
     * @param  Collection<string, Collection<int, Entry>>  $groups
     * @return Collection<int, array{key: string, keys: array<int, string>, names: array<int, string>, entries: Collection<int, Entry>, last: Entry, guess: Guess}>
     */
    private function repeating(Collection $groups): Collection
    {
        return $groups
            ->map(function (Collection $entries): ?array {
                $guess = $this->guess($entries);
                if ($guess === null || $this->isOver($entries, $guess)) {
                    return null;
                }

                return [
                    'key' => $entries->last()['key'],
                    'keys' => $entries->pluck('key')->unique()->values()->all(),
                    'names' => $entries->reverse()->unique('key')->pluck('description')->values()->all(),
                    'entries' => $entries->values(),
                    'last' => $entries->last(),
                    'guess' => $guess,
                ];
            })
            ->filter()
            ->values();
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

    private function withoutNumbers(string $key): string
    {
        return trim((string) preg_replace(['/\p{N}+/u', '/\s+/u'], ['', ' '], $key));
    }

    private function isAlike(string $known, string $other): bool
    {
        $known = $this->withoutNumbers($known);
        $other = $this->withoutNumbers($other);
        if ($known === '' || $other === '') {
            return false;
        }
        if ($known === $other) {
            return true;
        }

        // One more word: "Airtel recharge" and "Airtel recharge plan". Single words are too short to tell.
        $words = [explode(' ', $known), explode(' ', $other)];
        usort($words, fn (array $a, array $b): int => count($a) <=> count($b));
        if (count($words[0]) >= 2 && count($words[1]) === count($words[0]) + 1 && array_diff($words[0], $words[1]) === []) {
            return true;
        }

        similar_text($known, $other, $percent);

        return min(mb_strlen($known), mb_strlen($other)) >= 6 && $percent >= (float) config('recurring.same_item_percent');
    }
}
