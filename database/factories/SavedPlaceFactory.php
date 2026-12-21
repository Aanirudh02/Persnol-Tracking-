<?php

namespace Database\Factories;

use App\Models\SavedPlace;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedPlace>
 */
class SavedPlaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->streetName(),
            'latitude' => fake()->latitude(10.9, 11.1),
            'longitude' => fake()->longitude(76.9, 77.1),
            'keywords' => null,
        ];
    }
}
