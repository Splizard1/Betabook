<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    /**
     * Seed the three roles and assign roles to the existing demo staff accounts.
     */
    public function run(): void
    {
        DB::transaction(function () {
            foreach (['climber', 'moderator', 'admin'] as $name) {
                Role::firstOrCreate(['name' => $name]);
            }

            $demoRoles = [
                'aragorn@example.com' => 'admin',
                'legolas@example.com' => 'moderator',
            ];

            foreach ($demoRoles as $email => $name) {
                $role = Role::where('name', $name)->firstOrFail();

                User::where('email', $email)->update(['role_id' => $role->id]);
            }
        });
    }
}
