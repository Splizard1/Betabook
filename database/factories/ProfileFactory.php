<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'bio' => fake()->randomElement([
                'Weekend boulderer working on better footwork and a consistent warm-up.',
                'Usually found on the slab wall. Always happy to meet new climbing partners.',
                'Training for outdoor bouldering trips and slowly learning to trust small footholds.',
                'Climbing after work, sharing beta, and celebrating the small improvements.',
                'A fan of steep problems, good coffee, and long rests between attempts.',
            ]),
            'profile_picture_path' => null,
            'climbing_grade' => 'V'.fake()->numberBetween(0, 8),
            'climbing_since' => fake()->dateTimeBetween('-10 years', '-1 month')->format('Y-m-d'),
        ];
    }
}
