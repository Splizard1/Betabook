<?php

namespace Database\Seeders;

use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClimbSeeder extends Seeder
{
    /**
     * Add ten random V-grade climbs to existing gyms.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $gymIds = Gym::pluck('id');

            if ($gymIds->isEmpty()) {
                throw new RuntimeException('Seed gyms before running ClimbSeeder.');
            }

            Climb::factory()->count(10)->state(fn () => [
                'gym_id' => $gymIds->random(),
            ])->create();
        });
    }
}
