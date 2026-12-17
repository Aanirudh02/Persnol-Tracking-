<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * How often an item repeats: "1 month", "2 week", or no fixed time (both parts empty).
 */
final readonly class RecurringTiming
{
    public const ANY = 'any';

    /** The choices of every timing list, before "Set my own gap". */
    public const CHOICES = ['1 day' => 'Daily', '1 week' => 'Weekly', '1 month' => 'Monthly', '1 year' => 'Yearly', self::ANY => 'No fixed time'];

    public const UNITS = ['day' => 1.0, 'week' => 7.0, 'month' => 30.44, 'year' => 365.25];

    /** The groups of a Recurring page, in the order they are shown. */
    public const GROUPS = ['Daily', 'Weekly', 'Monthly', 'Yearly', 'Other gaps', 'No fixed time'];

    public function __construct(public ?int $count = null, public ?string $unit = null) {}

    /**
     * "1 month", "2 week" or "any".
     */
    public static function parse(?string $value): self
    {
        if (preg_match('/^([1-9]\d{0,2}) (day|week|month|year)$/', (string) $value, $parts) !== 1) {
            return new self;
        }

        return new self((int) $parts[1], $parts[2]);
    }

    public function value(): string
    {
        return $this->isFixed() ? $this->count.' '.$this->unit : self::ANY;
    }

    public function isFixed(): bool
    {
        return $this->count !== null && $this->unit !== null;
    }

    /**
     * Daily and no fixed time are counted for the month; single dates do not matter.
     */
    public function isCounted(): bool
    {
        return ! $this->isFixed() || $this->value() === '1 day';
    }

    public function label(): string
    {
        return self::CHOICES[$this->value()] ?? 'Every '.$this->count.' '.$this->unit.($this->count === 1 ? '' : 's');
    }

    public function group(): string
    {
        return self::CHOICES[$this->value()] ?? 'Other gaps';
    }

    /**
     * About how many days one turn is.
     */
    public function days(): float
    {
        return $this->isFixed() ? $this->count * self::UNITS[$this->unit] : 0.0;
    }

    /**
     * The date one or more turns later. Months and years keep the day, or take the last day of a shorter
     * month; $day is the wanted day of the month when the date itself was already shortened (31 → 28 → 31).
     */
    public function after(CarbonInterface $date, int $turns = 1, ?int $day = null): CarbonInterface
    {
        $count = ($this->count ?? 1) * $turns;
        if ($this->unit === 'day' || $this->unit === 'week') {
            return $date->copy()->addDays($count * ($this->unit === 'week' ? 7 : 1));
        }

        $month = $date->copy()->startOfMonth()->addMonthsNoOverflow($count * ($this->unit === 'year' ? 12 : 1));

        return $month->setDay(min($day ?? $date->day, $month->daysInMonth));
    }
}
