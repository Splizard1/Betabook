<?php

namespace Database\Factories;

use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Climb>
 */
class ClimbFactory extends Factory
{
    public function definition(): array
    {
        return [
            'gym_id' => Gym::factory(),
            'grade' => 'V'.fake()->numberBetween(0, 8),
            'grade_system' => 'V-scale',
            'colour' => fake()->randomElement(['Yellow', 'Teal', 'Blue', 'Red', 'Black', 'Purple', 'Orange']),
            'retired_at' => null,
        ];
    }
}
