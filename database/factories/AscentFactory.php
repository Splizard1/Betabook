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
            'completed_on' => function (array $attributes) {
                $earliest = now()->subMonths(3)->startOfDay();
                $climbingSince = User::findOrFail($attributes['user_id'])->profile?->climbing_since;

                if ($climbingSince !== null && $climbingSince->greaterThan($earliest)) {
                    $earliest = $climbingSince;
                }

                return fake()->dateTimeBetween($earliest, now())->format('Y-m-d');
            },
            'attempts' => fake()->numberBetween(1, 10),
            'notes' => fake()->optional()->randomElement([
                'Keeping my hips close to the wall helped with the final move.',
                'Used a heel hook to hold the tension through the steep section.',
                'Read the sequence from the ground and focused on quiet feet.',
                'A longer rest between attempts made the difference.',
                'Found a more controlled sequence after swapping beta with a friend.',
            ]),
        ];
    }
}
