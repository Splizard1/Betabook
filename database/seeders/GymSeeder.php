<?php

namespace Database\Seeders;

use App\Models\Gym;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GymSeeder extends Seeder
{
    /**
     * Add three random gyms.
     */
    public function run(): void
    {
        DB::transaction(function () {
            Gym::factory()->count(3)->create();
        });
    }
}
