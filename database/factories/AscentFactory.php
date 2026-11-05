<?php

namespace Database\Factories;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ascent>
 */
class AscentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'climb_id' => Climb::factory(),
            'completed_on' => fake()->dateTimeBetween('-3 months', 'now')->format('Y-m-d'),
            'attempts' => fake()->numberBetween(1, 10),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
