<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Post;

class PostTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::firstOrFail();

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
        Post::factory()->count(10)->create([
            'user_id' => $user->id,
        ]);
    }
}