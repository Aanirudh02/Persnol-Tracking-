<?php

namespace Database\Factories;

use App\Models\SpendingLimit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpendingLimit>
 */
class SpendingLimitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book' => 'normal',
            'category_id' => 0,
            'period' => 'month',
            'is_single' => false,
            'starts_on' => today()->startOfMonth(),
            'amount' => fake()->numberBetween(100, 10000),
        ];
    }
}
