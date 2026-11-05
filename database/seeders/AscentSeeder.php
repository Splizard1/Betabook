<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AscentSeeder extends Seeder
{
    /**
     * Seed sample ascents.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $gym = DB::table('gyms')
                ->where('name', 'Flashpoint Swansea')
                ->where('city', 'Swansea')
                ->firstOrFail();

            
            $ascents = [
                [
                    'email' => 'frodo@example.com',
                    'grade' => 'V2',
                    'completed_on' => '2026-10-20',
                    'attempts' => 2,
                    'notes' => 'A good warm-up before the long journey to the blue V3.',
                ],
                [
                    'email' => 'frodo@example.com',
                    'grade' => 'V3',
                    'completed_on' => '2026-10-21',
                    'attempts' => 4,
                    'notes' => 'First V3! Keeping my left foot higher helped with the mantle.',
                ],
                [
                    'email' => 'frodo@example.com',
                    'grade' => 'V3',
                    'completed_on' => '2026-10-22',
                    'attempts' => 1,
                    'notes' => 'Repeated the same climb today. Much smoother with the beta from yesterday.',
                ],
                [
                    'email' => 'sam@example.com',
                    'grade' => 'V3',
                    'completed_on' => '2026-10-21',
                    'attempts' => 3,
                    'notes' => 'Sent after Frodo showed me the footwork. Time for second breakfast.',
                ],
                [
                    'email' => 'aragorn@example.com',
                    'grade' => 'V4',
                    'completed_on' => '2026-10-21',
                    'attempts' => 2,
                    'notes' => 'A high right foot made the final move feel much more controlled.',
                ],
                [
                    'email' => 'legolas@example.com',
                    'grade' => 'V5',
                    'completed_on' => '2026-10-22',
                    'attempts' => 1,
                    'notes' => 'Sent first try. Quiet feet and a good rest before the last move.',
                ],
                [
                    'email' => 'gimli@example.com',
                    'grade' => 'V1',
                    'completed_on' => '2026-10-22',
                    'attempts' => 3,
                    'notes' => 'Finally trusted my feet. Dwarves can climb after all!',
                ],
            ];

            foreach ($ascents as $ascent) {
                //We use their email, which is unique, to finf their id.
                $user = User::where('email', $ascent['email'])->firstOrFail();

                // Look up existing records rather than assuming their numeric IDs.
                $climb = DB::table('climbs')
                    ->where('gym_id', $gym->id)
                    ->where('grade_system', 'V-scale')
                    ->where('grade', $ascent['grade'])
                    ->orderBy('id')
                    ->firstOrFail();

                $identity = [
                    'user_id' => $user->id,
                    'climb_id' => $climb->id,
                    'completed_on' => $ascent['completed_on'],
                ];

                $values = [
                    'attempts' => $ascent['attempts'],
                    'notes' => $ascent['notes'],
                    'updated_at' => now(),
                ];

                // Update these examples on reruns while preserving the repeat on another day.
                $existingAscent = DB::table('ascents')->where($identity);

                if ($existingAscent->exists()) {
                    $existingAscent->update($values);
                } else {
                    DB::table('ascents')->insert([
                        ...$identity,
                        ...$values,
                        'created_at' => now(),
                    ]);
                }
            }
        });
    }
}
