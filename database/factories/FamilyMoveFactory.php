<?php

namespace Database\Factories;

use App\Models\FamilyMove;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Money coming to the user from nobody yet: pass from_member_id and to_member_id.
 *
 * @extends Factory<FamilyMove>
 */
class FamilyMoveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => today(),
            'from_member_id' => null,
            'to_member_id' => null,
            'is_from_outside' => false,
            'amount' => fake()->numberBetween(10, 5000),
            'payment_method' => 'Cash',
            'notes' => null,
        ];
    }
}
