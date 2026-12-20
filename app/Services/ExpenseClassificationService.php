<?php

namespace App\Services;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * The tags of expenses (Necessary, Unnecessary, ...). Their names are the person's own list in Settings.
 * Expenses from before have other words for them; those stay as they are and are read as the name they mean.
 */
class ExpenseClassificationService
{
    /** Names used when the list is empty */
    private const NAMES = ['Necessary', 'Unnecessary', 'Luxury', 'Emergency'];

    /** Old word => the name it means */
    private const OLD_WORDS = ['necessary' => 'Necessary', 'unwanted' => 'Unnecessary', 'discretionary' => 'Unnecessary', 'luxury' => 'Luxury', 'emergency' => 'Emergency'];

    public function __construct(private OptionsService $options) {}

    /**
     * @return list<string>
     */
    public function names(int $userId): array
    {
        return $this->options->names('expense_classification', $userId) ?: self::NAMES;
    }

    /**
     * The name in the list that a saved tag means, or the tag itself when the list does not have it.
     */
    public function nameOf(?string $tag, int $userId): ?string
    {
        if (blank($tag)) {
            return null;
        }
        $names = $this->names($userId);
        if (in_array($tag, $names, true)) {
            return $tag;
        }
        $byWord = array_combine(array_map(mb_strtolower(...), $names), $names);
        $word = mb_strtolower($tag);

        return $byWord[$word] ?? $byWord[mb_strtolower(self::OLD_WORDS[$word] ?? '')] ?? $tag;
    }

    /**
     * What an expense gets when no tag is chosen.
     */
    public function standard(int $userId): string
    {
        return (string) $this->nameOf('necessary', $userId);
    }

    /**
     * Only expenses with this tag, whatever word they were saved with.
     */
    public function whereTagged(Builder $query, string $name, int $userId): void
    {
        $words = array_filter([mb_strtolower($name), ...array_keys(self::OLD_WORDS)], fn (string $word): bool => $this->nameOf($word, $userId) === $this->nameOf($name, $userId));
        $query->where(fn (Builder $query) => $query->where('classification', $name)->orWhereIn($query->raw('LOWER(classification)'), $words));
    }

    public function rule(int $userId): In
    {
        return Rule::in([...$this->names($userId), ...array_keys(self::OLD_WORDS)]);
    }
}
