<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GymClimbSeeder extends Seeder
{
    /**
     * Seed one gym and five example climbs using V grades.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $now = now();

            $gym = [
                'name' => 'Flashpoint Swansea',
                'city' => 'Swansea',
                'website' => 'https://flashpointswansea.com',
            ];

            $gymId = DB::table('gyms')
                ->where('name', $gym['name'])
                ->where('city', $gym['city'])
                ->value('id');

            if ($gymId === null) {
                $gymId = DB::table('gyms')->insertGetId([
                    ...$gym,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('gyms')->where('id', $gymId)->update([
                    ...$gym,
                    'updated_at' => $now,
                ]);
            }

            $climbs = [
                ['grade' => 'V1', 'colour' => 'Yellow'],
                ['grade' => 'V2', 'colour' => 'Green'],
                ['grade' => 'V3', 'colour' => 'Blue'],
                ['grade' => 'V4', 'colour' => 'Red'],
                ['grade' => 'V5', 'colour' => 'Red'],
            ];

            foreach ($climbs as $climb) {
                $attributes = [
                    'gym_id' => $gymId,
                    'grade' => $climb['grade'],
                    'grade_system' => 'V-scale',
                    'colour' => $climb['colour'],
                ];

                if (! DB::table('climbs')->where($attributes)->exists()) {
                    DB::table('climbs')->insert([
                        ...$attributes,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }
}
