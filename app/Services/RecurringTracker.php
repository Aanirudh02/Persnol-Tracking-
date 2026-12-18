<?php

namespace App\Services;

use App\Models\RecurringMark;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves what the user decided about recurring items: track, change, stop, start again, pause, resume, skip,
 * refuse, delete.
 * The entries themselves are never changed, apart from the link to their item.
 *
 * @phpstan-import-type Entry from RecurringEntries
 */
class RecurringTracker
{
    public function __construct(
        private RecurringEntries $entries,
        private RecurringFinder $finder,
    ) {}

    /**
     * Create or change a tracked item.
     *
     * @param  array{name: string, match: string, category_id?: int|string|null, timing: string, usual_amount?: float|string|null, next_date?: ?string, keys?: array<int, string>}  $data
     *                                                                                                                                                                                     keys: descriptions that belong to it besides its name
     */
    public function save(RecurringMark $mark, array $data): RecurringMark
    {
        return DB::transaction(function () use ($mark, $data): RecurringMark {
            $isItem = $data['match'] === RecurringMark::ITEM;
            $key = RecurringEntries::keyOf($data['name']);
            // The descriptions it already had stay with it when it gets another name
            $keys = collect([...$mark->keys(), ...($data['keys'] ?? [])])->map(fn (string $other): string => RecurringEntries::keyOf($other))
                ->filter(fn (string $other): bool => $other !== '' && $other !== $key)->unique()->values()->all();

            $mark->fill([
                'name' => $data['name'],
                'match' => $data['match'],
                $mark->book === 'personal' ? 'personal_category_id' : 'category_id' => $data['category_id'] ?? null,
                'match_key' => $isItem ? $key : null,
                'also_keys' => $isItem && $keys !== [] ? $keys : null,
                'refused_keys' => $isItem ? (array_values(array_diff($mark->refused_keys ?? [], [$key, ...$keys])) ?: null) : null,
                'usual_amount' => filled($data['usual_amount'] ?? null) ? $data['usual_amount'] : null,
                'status' => $mark->status ?? RecurringMark::TRACKED,
            ])->save();

            $this->forgetRefusals($mark);
            if (! $isItem) {
                $this->unlink($mark);
            }
            $entries = $this->entriesOf($mark);
            if ($isItem) {
                $this->link($mark, $entries);
            }
            $this->setTiming($mark, $data['timing'], $entries);

            $next = filled($data['next_date'] ?? null) ? Carbon::parse($data['next_date'])->startOfDay() : null;
            if ($next && ! $mark->timing()->isCounted()) {
                $this->setNextDate($mark, $next, $entries);
            }

            return $mark;
        });
    }

    /**
     * Changed at once from the list. When the entries say something else, that is not asked again.
     */
    public function changeTiming(RecurringMark $mark, string $timing): void
    {
        $entries = $this->entriesOf($mark);
        if ($entries->isNotEmpty()) {
            $mark->fill(['next_date' => null, 'next_date_after' => null]);
        }
        $this->setTiming($mark, $timing, $entries);
    }

    /**
     * "Keep it as it is": this new timing is not asked again.
     */
    public function refuseTiming(RecurringMark $mark, string $timing): void
    {
        $mark->update(['timing_refused' => RecurringTiming::parse($timing)->value(), 'set_by_user' => true]);
    }

    public function stop(RecurringMark $mark, string $date, ?string $reason): void
    {
        $mark->update(['status' => RecurringMark::STOPPED, 'stopped_on' => $date, 'stop_reason' => $reason, 'paused_on' => null, 'paused_until' => null, 'skipped_until' => null]);
    }

    /**
     * Nothing is expected until that day; without a day, until the user resumes it.
     */
    public function pause(RecurringMark $mark, ?string $until): void
    {
        $mark->update(['paused_on' => today(), 'paused_until' => $until]);
    }

    /**
     * Turns missed during the pause are over.
     */
    public function resume(RecurringMark $mark): void
    {
        $mark->update(['paused_on' => null, 'paused_until' => null, 'asked_on' => today()]);
    }

    /**
     * Leaves out the next turn. Returns the date that was skipped, or null when there is none.
     */
    public function skipNext(RecurringMark $mark): ?CarbonInterface
    {
        $next = app(ComingUpService::class)->nextDate($mark, $this->entriesOf($mark));
        if ($next !== null) {
            $mark->update(['skipped_until' => $next]);
        }

        return $next;
    }

    public function undoSkip(RecurringMark $mark): void
    {
        $mark->update(['skipped_until' => null]);
    }

    public function stillRunning(RecurringMark $mark): void
    {
        $mark->update(['asked_on' => today()]);
    }

    public function startAgain(RecurringMark $mark, ?string $nextDate): void
    {
        $mark->fill(['status' => RecurringMark::TRACKED, 'stopped_on' => null, 'stop_reason' => null, 'paused_on' => null, 'paused_until' => null, 'skipped_until' => null, 'asked_on' => today()])->save();
        if (filled($nextDate) && ! $mark->timing()->isCounted()) {
            $mark->update(['asked_on' => null]);
            $this->setNextDate($mark, Carbon::parse($nextDate)->startOfDay(), $this->entriesOf($mark));
        }
    }

    /**
     * The entries stay. Its descriptions, or its category, are kept as refused, so the app does not suggest it again.
     */
    public function delete(RecurringMark $mark): void
    {
        DB::transaction(function () use ($mark): void {
            $this->unlink($mark);
            $mark->update(['status' => RecurringMark::REFUSED]);
        });
    }

    /**
     * "Not recurring": never suggested again, but it can still be added by hand.
     *
     * @param  array<int, string>  $keys
     */
    public function refuse(int $userId, string $book, string $name, array $keys): RecurringMark
    {
        $keys = array_values(array_unique(array_filter(array_map(RecurringEntries::keyOf(...), $keys), fn (string $key): bool => $key !== '')));

        return RecurringMark::create([
            'user_id' => $userId,
            'book' => $book,
            'match' => RecurringMark::ITEM,
            'name' => $name,
            'match_key' => $keys[0] ?? RecurringEntries::keyOf($name),
            'also_keys' => array_slice($keys, 1) ?: null,
            'status' => RecurringMark::REFUSED,
        ]);
    }

    /**
     * "Not recurring" for a whole category.
     */
    public function refuseCategory(int $userId, string $book, int $categoryId, string $name): RecurringMark
    {
        return RecurringMark::create([
            'user_id' => $userId,
            'book' => $book,
            'match' => RecurringMark::CATEGORY,
            $book === 'personal' ? 'personal_category_id' : 'category_id' => $categoryId,
            'name' => $name,
            'status' => RecurringMark::REFUSED,
        ]);
    }

    /**
     * The answer to "Is this the same item?". Both answers are remembered.
     */
    public function answerSameItem(RecurringMark $mark, string $key, bool $isSame): void
    {
        $column = $isSame ? 'also_keys' : 'refused_keys';
        $mark->update([$column => array_values(array_unique([...($mark->{$column} ?? []), $key]))]);

        if ($isSame) {
            $this->link($mark, $this->entriesOf($mark));
        }
    }

    /**
     * Takes one entry out of an item. Its description has to be another one, or it would join again.
     */
    public function takeOut(RecurringMark $mark, int $entryId): void
    {
        RecurringEntries::modelOf($mark->book)::query()
            ->where('user_id', $mark->user_id)
            ->where('recurring_mark_id', $mark->id)
            ->whereKey($entryId)
            ->toBase()
            ->update(['recurring_mark_id' => null]);
    }

    /**
     * Every entry of one item, oldest first.
     *
     * @return Collection<int, Entry>
     */
    public function entriesOf(RecurringMark $mark): Collection
    {
        $marks = $this->entries->marks($mark->user_id, $mark->book);

        return $this->entries->byMark($this->entries->load($mark->user_id, $mark->book, fullHistory: true), $marks)[$mark->id] ?? collect();
    }

    /**
     * @param  Collection<int, Entry>  $entries
     */
    private function setTiming(RecurringMark $mark, string $value, Collection $entries): void
    {
        $timing = RecurringTiming::parse($value);
        $found = ($this->finder->guess($entries)['timing'] ?? null)?->value();

        $mark->update([
            'every_count' => $timing->count,
            'every_unit' => $timing->unit,
            'set_by_user' => true,
            'timing_refused' => $found !== null && $found !== $timing->value() ? $found : null,
        ]);
    }

    /**
     * Kept only when it is not what the entries already give.
     *
     * @param  Collection<int, Entry>  $entries
     */
    private function setNextDate(RecurringMark $mark, Carbon $next, Collection $entries): void
    {
        $mark->fill(['next_date' => null, 'next_date_after' => null, 'skipped_until' => null]);
        $worked = app(ComingUpService::class)->nextDate($mark, $entries);

        if ($worked === null || ! $worked->isSameDay($next)) {
            $mark->fill(['next_date' => $next, 'next_date_after' => $entries->last()['date'] ?? null]);
        }
        $mark->save();
    }

    /**
     * Linked entries stay with the item when their description is changed later.
     *
     * @param  Collection<int, Entry>  $entries
     */
    private function link(RecurringMark $mark, Collection $entries): void
    {
        $keys = $mark->keys();
        $ids = $entries->filter(fn (array $entry): bool => in_array($entry['key'], $keys, true))->flatMap(fn (array $entry): array => $entry['ids']);

        foreach ($ids->chunk(500) as $chunk) {
            RecurringEntries::modelOf($mark->book)::query()->whereKey($chunk->all())->toBase()->update(['recurring_mark_id' => $mark->id]);
        }
    }

    private function unlink(RecurringMark $mark): void
    {
        RecurringEntries::modelOf($mark->book)::query()->withTrashed()
            ->where('recurring_mark_id', $mark->id)
            ->toBase()
            ->update(['recurring_mark_id' => null]);
    }

    /**
     * An item the user tracks after all is not refused any more.
     */
    private function forgetRefusals(RecurringMark $mark): void
    {
        RecurringMark::query()
            ->where(['user_id' => $mark->user_id, 'book' => $mark->book, 'status' => RecurringMark::REFUSED])
            ->whereKeyNot($mark->id)
            ->get()
            ->each(function (RecurringMark $refused) use ($mark): void {
                if ($refused->match === RecurringMark::CATEGORY) {
                    if ($mark->match === RecurringMark::CATEGORY && $refused->bookCategory()?->id === $mark->bookCategory()?->id) {
                        $refused->delete();
                    }

                    return;
                }
                $left = array_values(array_diff($refused->keys(), $mark->keys()));
                $left === [] ? $refused->delete() : $refused->update(['match_key' => $left[0], 'also_keys' => array_slice($left, 1) ?: null]);
            });
    }
}
