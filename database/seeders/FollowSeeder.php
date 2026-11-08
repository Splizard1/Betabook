<?php

namespace Database\Seeders;

use App\Models\Follow;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FollowSeeder extends Seeder
{
    /**
     * Add up to twenty random follows without duplicates or self-follows.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $availableFollows = DB::table('users as followers')
                ->crossJoin('users as followed')
                ->whereColumn('followers.id', '<>', 'followed.id')
                ->whereNotExists(function (Builder $query) {
                    $query->selectRaw('1')->from('follows')
                        ->whereColumn('follows.follower_id', 'followers.id')
                        ->whereColumn('follows.followed_id', 'followed.id');
                })
                ->get(['followers.id as follower_id', 'followed.id as followed_id']);

            foreach (fake()->randomElements($availableFollows->all(), min(20, $availableFollows->count())) as $pair) {
                Follow::factory()->create([
                    'follower_id' => $pair->follower_id,
                    'followed_id' => $pair->followed_id,
                ]);
            }
        });
    }
}
