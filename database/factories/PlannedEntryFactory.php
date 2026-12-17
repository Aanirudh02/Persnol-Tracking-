<?php

namespace Database\Factories;

use App\Models\PlannedEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlannedEntry>
 */
class PlannedEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book' => 'normal',
            'name' => fake()->words(2, true),
            'amount' => fake()->numberBetween(50, 5000),
            'due_on' => today()->addDays(7),
        ];
    }
}
