<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CommentSeeder extends Seeder
{
    /**
     * Add twenty random comments to existing posts by existing users.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $userIds = User::pluck('id');
            $postIds = Post::pluck('id');

            if ($userIds->isEmpty() || $postIds->isEmpty()) {
                throw new RuntimeException('Seed users and posts before running CommentSeeder.');
            }

            // Pick an existing author and post for each generated comment.
            Comment::factory()->count(20)->state(fn () => [
                'user_id' => $userIds->random(),
                'post_id' => $postIds->random(),
            ])->create();
        });
    }
}
