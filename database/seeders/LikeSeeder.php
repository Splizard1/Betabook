<?php

namespace Database\Seeders;

use App\Models\Like;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LikeSeeder extends Seeder
{
    /**
     * Add up to thirty random likes using unused user/post pairs.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $availableLikes = DB::table('users')
                ->crossJoin('posts')
                ->whereNotExists(function (Builder $query) {
                    $query->selectRaw('1')->from('likes')
                        ->whereColumn('likes.user_id', 'users.id')
                        ->whereColumn('likes.post_id', 'posts.id');
                })
                ->get(['users.id as user_id', 'posts.id as post_id']);

            foreach (fake()->randomElements($availableLikes->all(), min(30, $availableLikes->count())) as $pair) {
                Like::factory()->create([
                    'user_id' => $pair->user_id,
                    'post_id' => $pair->post_id,
                ]);
            }
        });
    }
}
