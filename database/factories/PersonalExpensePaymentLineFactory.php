<?php

namespace Database\Factories;

use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpensePaymentLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PersonalExpensePaymentLine>
 */
class PersonalExpensePaymentLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'personal_expense_id' => function (): int {
                $user = User::factory()->create();
                $category = PersonalExpenseCategory::query()->create(['user_id' => $user->id, 'name' => 'Family '.fake()->unique()->numberBetween(1, 99999)]);

                return PersonalExpense::query()->create([
                    'user_id' => $user->id,
                    'category_id' => $category->id,
                    'amount' => 500,
                    'date' => now()->toDateString(),
                    'payment_method' => 'UPI + Cash',
                ])->id;
            },
            'payment_method' => 'UPI',
            'amount' => fake()->randomFloat(2, 10, 500),
            'change_received' => null,
            'position' => 0,
        ];
    }

    public function withChange(float $change): static
    {
        return $this->state(fn (): array => ['change_received' => $change]);
    }
}
