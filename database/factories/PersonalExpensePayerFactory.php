<?php

namespace Database\Factories;

use App\Models\PersonalExpensePayer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Give it a personal_expense_id.
 *
 * @extends Factory<PersonalExpensePayer>
 */
class PersonalExpensePayerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => PersonalExpensePayer::ME,
            'amount_given' => fake()->randomFloat(2, 10, 500),
            'change_back' => 0,
            'payment_method' => 'Cash',
            'position' => 0,
        ];
    }
}
