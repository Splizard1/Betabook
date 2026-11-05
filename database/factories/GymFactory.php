<?php

namespace Database\Factories;

use App\Models\Gym;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gym>
 */
class GymFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Climbing',
            'city' => fake()->city(),
            'address' => fake()->streetAddress(),
            'website' => null,
        ];
    }
}
