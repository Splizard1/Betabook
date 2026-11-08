<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ManualFollowSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $follows = [
                ['follower' => 'sam@example.com', 'followed' => 'frodo@example.com'],
                ['follower' => 'frodo@example.com', 'followed' => 'sam@example.com'],
                ['follower' => 'frodo@example.com', 'followed' => 'aragorn@example.com'],
                ['follower' => 'gimli@example.com', 'followed' => 'legolas@example.com'],
                ['follower' => 'legolas@example.com', 'followed' => 'aragorn@example.com'],
            ];

            foreach ($follows as $follow) {
                // Emails locate the users, the follows table stores their IDs.
                $follower = User::where('email', $follow['follower'])->firstOrFail();
                $followed = User::where('email', $follow['followed'])->firstOrFail();

                $attributes = [
                    'follower_id' => $follower->id,
                    'followed_id' => $followed->id,
                ];

                // Keep existing follows so rerunning the seeder creates no duplicates.
                if (! DB::table('follows')->where($attributes)->exists()) {
                    DB::table('follows')->insert([
                        ...$attributes,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
}
