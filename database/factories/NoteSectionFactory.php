<?php

namespace Database\Factories;

use App\Models\NoteSection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoteSection>
 */
class NoteSectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'name' => ucfirst(fake()->unique()->word())];
    }
}
