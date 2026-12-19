<?php

namespace Database\Factories;

use App\Models\TodoTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TodoTask>
 */
class TodoTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'title' => fake()->sentence(3), 'priority' => 'low', 'due_on' => null, 'done_at' => null];
    }
}
