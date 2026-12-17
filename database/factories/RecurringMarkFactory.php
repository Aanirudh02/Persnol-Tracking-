<?php

namespace Database\Factories;

use App\Models\RecurringMark;
use App\Models\User;
use App\Services\RecurringEntries;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringMark>
 */
class RecurringMarkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book' => 'normal',
            'match' => RecurringMark::ITEM,
            'name' => fake()->unique()->words(2, true),
            'match_key' => fn (array $attributes): string => RecurringEntries::keyOf($attributes['name']),
            'every_count' => 1,
            'every_unit' => 'month',
            'status' => RecurringMark::TRACKED,
        ];
    }

    public function stopped(): static
    {
        return $this->state(['status' => RecurringMark::STOPPED, 'stopped_on' => today()]);
    }
}
