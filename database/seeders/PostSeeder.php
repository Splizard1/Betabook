<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

class PostSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::where('email', 'test@example.com')->firstOrFail();

        $manualPosts = [
            'Just completed my first V4!',
            'Hey guys, looking for beta on the blue V5 topout',
            'Anyone climbing at Flashpoint this weekend?',
            'Any advice on footwork?',
            'The new set rocks! ha',
        ];

        foreach ($manualPosts as $body) {
            $post = new Post;
            $post->user_id = $user->id;
            $post->body = $body;
            $post->save();
        }
        $userIds = User::pluck('id');

        Post::factory()->count(10)->state(fn () => [
            'user_id' => $userIds->random(),
        ])->create();
    }
}
