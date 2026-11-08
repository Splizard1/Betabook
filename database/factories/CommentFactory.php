<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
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
            'post_id' => Post::factory(),
            'body' => fake()->randomElement([
                'Nice send! The last move looked tricky.',
                'Try keeping your hips closer to the wall and trusting the footholds.',
                'I found a heel hook helped me stay on through the overhang.',
                'Happy to join your next session. It would be good to swap beta.',
                'Taking a proper rest between attempts helped me finish my project.',
                'Thanks for sharing the beta. I will try that foot placement next time.',
            ]),
        ];
    }
}
