<?php

namespace App\Services;

/**
 * The "+" menu: shortcuts to the Add form of each page. Their address carries the page they were opened from
 * (?back=), and ReturnToQuickRecord goes back there once the entry is saved.
 */
class QuickRecordService
{
    public const PARAMETER = 'back';

    /** name => [tick, route, its parameters, icon] */
    private const ITEMS = [
        'Expense' => ['expenses.create', 'expenses.create', [], 'trending-down'],
        'Personal expense' => ['personal-expenses.create', 'personal-expenses.create', [], 'user'],
        'Approximation' => ['approximations.create', 'approximations.create', [], 'tag'],
        'Income' => ['income.create', 'income.create', [], 'trending-up'],
        'Food' => ['food.create', 'food.index', ['add' => 1], 'coffee'],
        'Trip' => ['scooter.create', 'scooter.create', [], 'navigation'],
        'Activity' => ['activities.create', 'activities.create', [], 'activity'],
        'Mistake' => ['mistakes.create', 'mistakes.create', [], 'alert-triangle'],
        'Lesson' => ['mistakes.create', 'lessons.create', [], 'alert-triangle'],
        'Note' => ['notes.create', 'notes.create', [], 'file-text'],
        'To-do' => ['todos.create', 'todos.index', ['add' => 1], 'calendar'],
    ];

    public function __construct(private AccessService $access) {}

    /**
     * What the signed-in person may add to the records that are open.
     *
     * @return array<string, array{url: string, icon: string}>
     */
    public function items(): array
    {
        return collect(self::ITEMS)
            ->filter(fn (array $item): bool => $this->access->allowsHere($item[0]))
            ->map(fn (array $item): array => ['url' => self::url($item[1], $item[2]), 'icon' => $item[3]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function url(string $route, array $parameters = []): string
    {
        // Opened from a form that was opened by "+" itself: go back to where that one started
        $back = self::safe(request()->query(self::PARAMETER)) ?? (request()->isMethod('GET') ? self::safe(request()->getRequestUri()) : null);

        return route($route, [...$parameters, ...($back === null ? [] : [self::PARAMETER => $back])]);
    }

    /**
     * Only an address inside this site.
     */
    public static function safe(mixed $address): ?string
    {
        return is_string($address) && preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7F]*$#D', $address) === 1 ? $address : null;
    }
}
