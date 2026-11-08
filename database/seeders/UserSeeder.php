<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UserSeeder extends Seeder
{
    /**
     * Add ten random users and fill in any missing profiles.
     */
    public function run(): void
    {
        DB::transaction(function () {
            User::factory()->count(10)->create();

            // Preserve existing profiles, including the Fellowship characters.
            $userIdsWithoutProfiles = User::whereNotIn('id', Profile::select('user_id'))->pluck('id');

            foreach ($userIdsWithoutProfiles as $userId) {
                Profile::factory()->create(['user_id' => $userId]);
            }
        });
    }
}
