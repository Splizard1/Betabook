<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_default_to_climber(): void
    {
        $generated = User::factory()->create();
        $registered = User::create([
            'name' => 'New Climber',
            'email' => 'new-climber@example.com',
            'password' => 'password',
        ]);

        $this->assertSame('climber', $generated->role->name);
        $this->assertSame('climber', $registered->fresh()->role->name);
        $this->assertFalse($registered->isFillable('role_id'));
    }

    public function test_roles_are_seeded_once_and_have_many_users(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $moderator = Role::where('name', 'moderator')->firstOrFail();
        $users = User::factory()->count(2)->for($moderator)->create();

        $this->assertDatabaseCount('roles', 3);
        $this->assertEqualsCanonicalizing($users->modelKeys(), $moderator->users->modelKeys());
        $this->assertTrue($users->first()->role->is($moderator));
    }

    public function test_a_role_with_users_cannot_be_deleted(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        $user->role->delete();
    }

    public function test_role_migration_backfills_existing_users_and_can_be_rolled_back(): void
    {
        $migration = require database_path('migrations/2026_11_08_120001_add_role_id_to_users_table.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'role_id'));

        $userId = DB::table('users')->insertGetId([
            'name' => 'Existing Climber',
            'email' => 'existing-climber@example.com',
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'role_id'));
        $this->assertSame('climber', User::findOrFail($userId)->role->name);
    }
}
