<?php

namespace Database\Factories;

use App\Models\MoneyBack;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MoneyBack>
 */
class MoneyBackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => MoneyBack::KIND_REFUND,
            'amount' => fake()->randomFloat(2, 10, 500),
            'payment_method' => 'Cash',
            'date' => now()->toDateString(),
            'time' => '10:00',
            'person' => null,
            'note' => null,
        ];
    }

    public function givenBack(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyBack::KIND_GIVEN_BACK]);
    }

    public function paidBack(string $person = 'Sanjeev bro'): static
    {
        return $this->state(fn (): array => ['kind' => MoneyBack::KIND_PAID_BACK, 'person' => $person]);
    }
}
