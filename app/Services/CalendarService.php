<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\FoodEntry;
use App\Models\Note;
use App\Models\ScooterTrip;
use App\Models\TodoTask;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Everything on the days of the Calendar, only what the signed-in person may see. Money is the same as in the
 * Finance Hub: an expense in both lists counts once, under Personal, and voluntary and archived ones are left out.
 *
 * @phpstan-type Event array{kind: string, date: string, name: string, detail: string, amount: ?float, back: float, url: string}
 */
class CalendarService
{
    public const KINDS = ['expense' => 'Expenses', 'personal' => 'Personal expenses', 'note' => 'Notes', 'todo' => 'To-do', 'other' => 'Trips, activities, food'];

    /** The pages whose view tick shows a kind; any of them is enough */
    private const PAGES = [
        'expense' => ['expenses'], 'personal' => ['personal-expenses'], 'note' => ['notes'], 'todo' => ['todos'], 'other' => ['scooter', 'activities', 'food'],
    ];

    public function __construct(private AccessService $access, private FinanceHubService $hub) {}

    /**
     * @return array<string, string>
     */
    public function kinds(): array
    {
        return array_filter(self::KINDS, fn (string $kind): bool => collect(self::PAGES[$kind])->contains($this->sees(...)), ARRAY_FILTER_USE_KEY);
    }

    /**
     * By day, then in the order of the kinds.
     *
     * @return Collection<string, Collection<int, Event>>
     */
    public function days(int $userId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $inDays = fn (Builder $query, string $column = 'date'): Builder => $query->where('user_id', $userId)
            ->whereDate($column, '>=', $from->toDateString())
            ->whereDate($column, '<=', $to->toDateString());

        return collect()
            ->concat($this->money($userId, $from, $to))
            ->concat($this->sees('notes') ? $inDays(Note::query()->with('section'))->orderBy('id')->get()->map(fn (Note $note): array => $this->event(
                'note', $note->date, $note->title, $note->is_my_day ? str($note->content)->limit(80)->toString() : $note->sectionName(), route('notes.show', $note),
            )) : [])
            ->concat($this->sees('todos') ? $inDays(TodoTask::query(), 'due_on')->orderBy('id')->get()->map(fn (TodoTask $task): array => $this->event(
                'todo', $task->due_on, $task->title, TodoTask::STATUSES[$task->status()].($task->isLate() ? ', late' : ''), route('todos.show', $task),
            )) : [])
            ->concat($this->sees('scooter') ? $inDays(ScooterTrip::query())->orderBy('start_time')->get()->map(fn (ScooterTrip $trip): array => $this->event(
                'other', $trip->date, $trip->title ?: 'Trip', 'Trip'.($trip->distance_km ? ', '.round($trip->distance_km, 1).' km' : ''),
                $this->access->allowsHere('scooter.edit') ? route('scooter.edit', $trip) : route('scooter.index'),
            )) : [])
            ->concat($this->sees('activities') ? $inDays(Activity::query())->orderBy('start_time')->get()->map(fn (Activity $activity): array => $this->event(
                'other', $activity->date, $activity->title, 'Activity'.($activity->location ? ', '.$activity->location : ''), route('activities.index', ['date' => $activity->date->toDateString()]),
            )) : [])
            ->concat($this->sees('food') ? $inDays(FoodEntry::query())->orderBy('time')->get()->map(fn (FoodEntry $food): array => $this->event(
                // No amount of its own: what was paid is an expense already
                'other', $food->date, $food->item_name, $food->is_snack ? 'Snack' : 'Food', route('food.index', $food->book === 'personal' ? ['book' => 'personal'] : []),
            )) : [])
            ->groupBy('date');
    }

    /**
     * @return Collection<int, Event>
     */
    private function money(int $userId, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $view = match ([$this->sees('expenses'), $this->sees('personal-expenses')]) {
            [true, true] => 'all',
            [true, false] => 'normal',
            [false, true] => 'personal',
            default => null,
        };

        return $view === null ? collect() : $this->hub->entries($userId, $view, $from, $to)->map(fn (array $row): array => $this->event(
            $row['book'] === 'personal' ? 'personal' : 'expense', $row['date'], $row['name'],
            implode(' · ', array_filter([$row['name'] === $row['category'] ? null : $row['category'], $row['method'], $row['by'], $row['approx'] ? 'Approx' : null])), $row['url'], $row['amount'], $row['back'],
        ));
    }

    /**
     * @return Event
     */
    private function event(string $kind, CarbonInterface $date, string $name, string $detail, string $url, ?float $amount = null, float $back = 0.0): array
    {
        return ['kind' => $kind, 'date' => $date->toDateString(), 'name' => $name, 'detail' => $detail, 'amount' => $amount, 'back' => $back, 'url' => $url];
    }

    private function sees(string $page): bool
    {
        return $this->access->allowsHere($page.'.view');
    }
}
