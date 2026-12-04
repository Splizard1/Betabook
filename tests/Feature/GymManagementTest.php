<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GymManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_verified_member_can_create_a_gym_and_becomes_its_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($owner)->postJson('/api/gyms', [
            'name' => 'Beta Works',
            'city' => 'Leeds',
            'website' => 'https://example.com',
            'owner_id' => $otherUser->id,
        ])->assertCreated()->assertJsonPath('owner_id', $owner->id)->assertJsonPath('climbs_count', 0);

        $gym = Gym::findOrFail($response->json('id'));
        $this->assertTrue($gym->owner->is($owner));
        $this->assertTrue($owner->ownedGyms()->sole()->is($gym));
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'name' => 'Beta Works', 'city' => 'Leeds']);
    }

    public function test_an_owner_can_edit_gym_details_but_cannot_transfer_ownership(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $gym = Gym::factory()->for($owner, 'owner')->create(['website' => 'https://example.com']);

        $this->actingAs($owner)->patchJson('/api/gyms/'.$gym->id, [
            'city' => 'York',
            'website' => null,
            'owner_id' => $otherUser->id,
        ])->assertOk()->assertJsonPath('city', 'York')->assertJsonPath('website', null)
            ->assertJsonPath('name', $gym->name)->assertJsonPath('owner_id', $owner->id);

        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'city' => 'York', 'website' => null, 'owner_id' => $owner->id]);
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_non_owners_cannot_edit_or_claim_a_gym_and_receive_403(string $roleName): void
    {
        $user = $this->userWithRole($roleName);
        $gym = Gym::factory()->create(['name' => 'Existing unassigned gym']);

        $this->actingAs($user)->patchJson('/api/gyms/'.$gym->id, [
            'name' => 'Attempted takeover',
            'owner_id' => $user->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'name' => 'Existing unassigned gym', 'owner_id' => null]);
    }

    public static function nonOwnerRoles(): array
    {
        return [
            'climber' => ['climber'],
            'moderator' => ['moderator'],
        ];
    }

    public function test_admins_can_assign_and_remove_owners_for_existing_gyms(): void
    {
        $admin = $this->userWithRole('admin');
        $owner = User::factory()->create();
        $gym = Gym::factory()->create();

        $this->actingAs($admin)->patchJson('/api/gyms/'.$gym->id, ['owner_id' => (string) $owner->id])
            ->assertOk()->assertJsonPath('owner_id', $owner->id);
        $this->actingAs($owner)->patchJson('/api/gyms/'.$gym->id, ['name' => 'Owner managed'])
            ->assertOk()->assertJsonPath('name', 'Owner managed');
        $this->actingAs($admin)->patchJson('/api/gyms/'.$gym->id, ['owner_id' => null])
            ->assertOk()->assertJsonPath('owner_id', null);
        $this->actingAs($owner)->patchJson('/api/gyms/'.$gym->id, ['name' => 'No longer allowed'])
            ->assertForbidden();

        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'owner_id' => null, 'name' => 'Owner managed']);
    }

    public function test_invalid_gym_details_and_invalid_admin_owner_assignments_return_422(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->postJson('/api/gyms', [
            'name' => '',
            'city' => ['unexpected'],
            'website' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'city', 'website']);
        $this->assertDatabaseCount('gyms', 0);

        $gym = Gym::factory()->for($owner, 'owner')->create();
        $this->patchJson('/api/gyms/'.$gym->id, ['city' => null])->assertUnprocessable()->assertJsonValidationErrors('city');
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'city' => $gym->city]);

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->patchJson('/api/gyms/'.$gym->id, ['owner_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'owner_id' => $owner->id]);
    }

    public function test_management_requires_login_and_a_verified_email(): void
    {
        $owner = User::factory()->unverified()->create();
        $gym = Gym::factory()->for($owner, 'owner')->create();

        $this->postJson('/api/gyms', ['name' => 'Anonymous', 'city' => 'Leeds'])->assertUnauthorized();
        $this->patchJson('/api/gyms/'.$gym->id, ['name' => 'Anonymous'])->assertUnauthorized();

        $this->actingAs($owner)->postJson('/api/gyms', ['name' => 'Unverified', 'city' => 'Leeds'])->assertStatus(409);
        $this->patchJson('/api/gyms/'.$gym->id, ['name' => 'Unverified'])->assertStatus(409);

        $this->assertDatabaseCount('gyms', 1);
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'name' => $gym->name]);
    }

    public function test_deleting_an_owner_preserves_the_gym_and_its_climbs(): void
    {
        $owner = User::factory()->create();
        $gym = Gym::factory()->for($owner, 'owner')->create();
        $climb = Climb::factory()->for($gym)->create();

        $owner->delete();

        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'owner_id' => null]);
        $this->assertModelExists($climb);
    }

    private function userWithRole(string $name): User
    {
        $role = Role::query()->where('name', $name)->first();

        if ($role === null) {
            $role = new Role;
            $role->name = $name;
            $role->save();
        }

        return User::factory()->for($role)->create();
    }
}
