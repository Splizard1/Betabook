<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GymManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_gym_proposal_only_becomes_public_and_grants_ownership_after_staff_approval(): void
    {
        $owner = User::factory()->create();
        $moderator = $this->userWithRole('moderator');
        Http::preventStrayRequests();
        Http::fake([
            'api.postcodes.io/postcodes/LS11AA' => Http::response([
                'result' => ['postcode' => 'LS1 1AA', 'latitude' => 53.8, 'longitude' => -1.55],
            ]),
        ]);

        $response = $this->actingAs($owner)->postJson('/api/gyms', [
            'name' => 'Beta Works',
            'city' => 'Leeds',
            'website' => 'https://example.com',
            'address' => '1 Station Road',
            'postcode' => 'ls1 1aa',
        ])->assertAccepted()->assertJsonPath('status', GymRequest::PENDING)
            ->assertJsonPath('gym_details.postcode', 'LS1 1AA');

        $this->assertDatabaseCount('gyms', 0);
        $url = '/api/gym-requests/'.$response->json('id');
        $this->patchJson($url, ['status' => 'approved'])->assertForbidden();
        $approved = $this->actingAs($moderator)->patchJson($url, ['status' => 'approved'])
            ->assertOk()->assertJsonPath('status', GymRequest::APPROVED);

        $gym = Gym::findOrFail($approved->json('gym_id'));
        $this->assertTrue($gym->isOwnedBy($owner));
        $this->assertTrue($owner->ownedGyms()->sole()->is($gym));
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'name' => 'Beta Works', 'city' => 'Leeds', 'latitude' => 53.8]);
    }

    public function test_an_owner_can_edit_gym_details_but_cannot_assign_an_owner_directly(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create(['website' => 'https://example.com']);

        $this->actingAs($owner)->patchJson('/api/gyms/'.$gym->id, [
            'city' => 'York',
            'website' => null,
        ])->assertOk()->assertJsonPath('city', 'York')->assertJsonPath('website', null)
            ->assertJsonPath('name', $gym->name)->assertJsonPath('owner_id', $owner->id);

        $this->patchJson('/api/gyms/'.$gym->id, ['owner_id' => $otherUser->id])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'city' => 'York', 'website' => null]);
        $this->assertTrue($gym->owners()->sole()->is($owner));
    }

    #[DataProvider('nonOwnerRoles')]
    public function test_non_owners_cannot_edit_or_take_ownership_through_a_gym_update(string $roleName): void
    {
        $user = $this->userWithRole($roleName);
        $gym = Gym::factory()->create(['name' => 'Existing unassigned gym']);

        $this->actingAs($user)->patchJson('/api/gyms/'.$gym->id, [
            'name' => 'Attempted takeover',
            'owner_id' => $user->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'name' => 'Existing unassigned gym']);
        $this->assertFalse($gym->owners()->exists());
    }

    public static function nonOwnerRoles(): array
    {
        return [
            'climber' => ['climber'],
            'moderator' => ['moderator'],
        ];
    }

    public function test_admins_can_review_claims_and_transfers_while_preserving_co_owners(): void
    {
        $admin = $this->userWithRole('admin');
        $owner = User::factory()->create();
        $coOwner = User::factory()->create();
        $recipient = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $url = '/api/gyms/'.$gym->id;

        $claim = $this->actingAs($coOwner)->postJson($url.'/ownership-requests')->assertAccepted();
        $this->patchJson($url, ['city' => 'York'])->assertForbidden();
        $this->actingAs($admin)->patchJson('/api/gym-requests/'.$claim->json('id'), ['status' => 'approved'])->assertOk();
        $this->actingAs($coOwner)->patchJson($url, ['city' => 'York'])->assertOk()->assertJsonPath('city', 'York');

        $transfer = $this->actingAs($owner)->postJson($url.'/ownership-transfers', [
            'recipient_id' => $recipient->id,
        ])->assertAccepted();
        $this->actingAs($admin)->patchJson('/api/gym-requests/'.$transfer->json('id'), ['status' => 'approved'])->assertOk();

        $this->assertTrue($gym->isOwnedBy($coOwner));
        $this->assertTrue($gym->isOwnedBy($recipient));
        $this->assertFalse($gym->isOwnedBy($owner));
        $this->actingAs($owner)->patchJson($url, ['city' => 'Leeds'])->assertForbidden();
    }

    public function test_invalid_gym_details_and_direct_admin_owner_assignments_return_422(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->postJson('/api/gyms', [
            'name' => '',
            'city' => ['unexpected'],
            'website' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'city', 'website', 'address', 'postcode']);
        $this->assertDatabaseCount('gyms', 0);
        $this->assertDatabaseCount('gym_requests', 0);

        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $this->patchJson('/api/gyms/'.$gym->id, ['city' => null])->assertUnprocessable()->assertJsonValidationErrors('city');
        $this->assertDatabaseHas('gyms', ['id' => $gym->id, 'city' => $gym->city]);

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->patchJson('/api/gyms/'.$gym->id, ['owner_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->assertTrue($gym->owners()->sole()->is($owner));
    }

    public function test_management_requires_login_and_a_verified_email(): void
    {
        $owner = User::factory()->unverified()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();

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
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $climb = Climb::factory()->for($gym)->create();

        $owner->delete();

        $this->assertModelExists($gym);
        $this->assertFalse($gym->owners()->exists());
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
