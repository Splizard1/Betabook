<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! User::where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }

        $this->call(GymClimbSeeder::class);
        $this->call(ClimbSeeder::class);
        $this->call(PostTableSeeder::class);
        $this->call(FellowshipSeeder::class);
        $this->call(CommentSeeder::class);
        $this->call(AscentSeeder::class);
        $this->call(RandomAscentSeeder::class);
        $this->call(FollowSeeder::class);
    }
}
