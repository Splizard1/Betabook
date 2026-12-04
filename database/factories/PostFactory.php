<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $grade = 'V'.fake()->numberBetween(0, 8);

        return [
            'user_id' => User::factory(),
            'climb_id' => null,
            'body' => fake()->randomElement([
                "Finally sent my {$grade} project after working on the last move all week!",
                "Any footwork tips for the new {$grade} problems? I keep cutting loose on the overhang.",
                'Looking for a climbing partner this weekend. Anyone up for a session?',
                'A longer warm-up and quieter feet made a big difference in my session today.',
                "Working on a {$grade} slab problem. Reading the sequence before pulling on really helps.",
            ]),
            'image_path' => null,
        ];
    }
}
