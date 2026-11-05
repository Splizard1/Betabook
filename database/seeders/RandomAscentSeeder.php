<?php

namespace Database\Seeders;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RandomAscentSeeder extends Seeder
{
    /**
     * Add thirty random ascents by existing users on active climbs.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $userIds = User::pluck('id');
            $climbIds = Climb::whereNull('retired_at')->pluck('id');

            if ($userIds->isEmpty() || $climbIds->isEmpty()) {
                throw new RuntimeException('Seed users and active climbs before running RandomAscentSeeder.');
            }

            Ascent::factory()->count(30)->state(fn () => [
                'user_id' => $userIds->random(),
                'climb_id' => $climbIds->random(),
            ])->create();
        });
    }
}
