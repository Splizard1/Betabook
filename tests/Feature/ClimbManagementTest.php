<?php

namespace Tests\Feature;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\Gym;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClimbManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owners_can_create_climbs_only_at_the_gym_in_the_route(): void
    {
        $owner = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $otherGym = Gym::factory()->create();

        $this->actingAs($owner)->postJson('/api/gyms/'.$gym->id.'/climbs', [
            'grade' => 'V4',
            'grade_system' => 'V-scale',
            'colour' => 'Blue',
            'gym_id' => $otherGym->id,
        ])->assertCreated()->assertJsonPath('gym_id', $gym->id)->assertJsonPath('grade', 'V4')
            ->assertJsonPath('retired_at', null);

        $this->assertDatabaseHas('climbs', ['gym_id' => $gym->id, 'grade' => 'V4', 'grade_system' => 'V-scale']);
        $this->assertDatabaseCount('climbs', 1);
    }

    public function test_owners_can_edit_climb_details_but_cannot_move_the_climb_or_forge_retirement_dates(): void
    {
        $owner = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $climb = Climb::factory()->for($gym)->create(['grade' => 'V3', 'grade_system' => 'V-scale', 'colour' => 'Blue']);
        $otherGym = Gym::factory()->create();

        $this->actingAs($owner)->patchJson('/api/climbs/'.$climb->id, [
            'grade' => 'V5',
            'colour' => null,
            'gym_id' => $otherGym->id,
            'retired_at' => '2099-01-01',
        ])->assertOk()->assertJsonPath('grade', 'V5')->assertJsonPath('grade_system', 'V-scale')
            ->assertJsonPath('gym_id', $gym->id)->assertJsonPath('colour', null)->assertJsonPath('retired_at', null);

        $this->assertDatabaseHas('climbs', ['id' => $climb->id, 'gym_id' => $gym->id, 'grade' => 'V5']);
    }

    public function test_retiring_and_reactivating_a_climb_preserves_beta_and_ascent_history(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $climb = Climb::factory()->for($gym)->create();
        $post = Post::factory()->for($climb)->create();
        $ascent = Ascent::factory()->for($climb)->create();

        $response = $this->actingAs($owner)->patchJson('/api/climbs/'.$climb->id, ['retired' => true])
            ->assertOk()->assertJsonPath('posts_count', 1)->assertJsonPath('ascents_count', 1);
        $retiredAt = $response->json('retired_at');
        $this->assertNotNull($retiredAt);
        $this->getJson('/api/gyms/'.$gym->id.'/climbs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/climbs/'.$climb->id)->assertOk()->assertJsonPath('retired_at', $retiredAt);
        $this->getJson('/api/climbs/'.$climb->id.'/posts')->assertOk()->assertJsonPath('data.0.id', $post->id);

        $this->travel(1)->hours();
        $this->patchJson('/api/climbs/'.$climb->id, ['retired' => true])
            ->assertOk()->assertJsonPath('retired_at', $retiredAt);
        $this->patchJson('/api/climbs/'.$climb->id, ['retired' => false])->assertOk()->assertJsonPath('retired_at', null);
        $this->getJson('/api/gyms/'.$gym->id.'/climbs')->assertOk()->assertJsonPath('data.0.id', $climb->id);

        $this->assertModelExists($post);
        $this->assertModelExists($ascent);
    }

    public function test_other_members_cannot_create_edit_or_retire_a_gyms_climbs_and_receive_403(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $climb = Climb::factory()->for($gym)->create(['grade' => 'V3']);

        $this->actingAs($otherUser)->postJson('/api/gyms/'.$gym->id.'/climbs', [])->assertForbidden();
        $this->patchJson('/api/climbs/'.$climb->id, [
            'grade' => 'V8',
            'retired' => true,
            'owner_id' => $otherUser->id,
        ])->assertForbidden();

        $this->assertDatabaseCount('climbs', 1);
        $this->assertDatabaseHas('climbs', ['id' => $climb->id, 'grade' => 'V3', 'retired_at' => null]);
    }

    public function test_admins_can_manage_climbs_at_unassigned_gyms(): void
    {
        $role = new Role;
        $role->name = 'admin';
        $role->save();
        $admin = User::factory()->for($role)->create();
        $gym = Gym::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/gyms/'.$gym->id.'/climbs', [
            'grade' => '6B+',
            'grade_system' => 'Font',
        ])->assertCreated()->assertJsonPath('gym_id', $gym->id);

        $this->patchJson('/api/climbs/'.$response->json('id'), ['retired' => true])->assertOk();
        $this->assertDatabaseCount('climbs', 1);
        $this->assertNotNull(Climb::findOrFail($response->json('id'))->retired_at);
    }

    public function test_invalid_climb_fields_return_422_without_saving_changes(): void
    {
        $owner = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();

        $this->actingAs($owner)->postJson('/api/gyms/'.$gym->id.'/climbs', [
            'grade' => '',
            'grade_system' => ['unexpected'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['grade', 'grade_system']);
        $this->assertDatabaseCount('climbs', 0);

        $climb = Climb::factory()->for($gym)->create(['grade' => 'V3']);
        $this->patchJson('/api/climbs/'.$climb->id, ['grade' => 'V4', 'retired' => 'not-a-boolean'])
            ->assertUnprocessable()->assertJsonValidationErrors('retired');
        $this->assertDatabaseHas('climbs', ['id' => $climb->id, 'grade' => 'V3', 'retired_at' => null]);
    }

    public function test_climb_management_requires_login_and_email_verification(): void
    {
        $owner = User::factory()->unverified()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create();
        $climb = Climb::factory()->for($gym)->create();

        $this->postJson('/api/gyms/'.$gym->id.'/climbs', [])->assertUnauthorized();
        $this->patchJson('/api/climbs/'.$climb->id, ['retired' => true])->assertUnauthorized();
        $this->actingAs($owner)->postJson('/api/gyms/'.$gym->id.'/climbs', [])->assertStatus(409);
        $this->patchJson('/api/climbs/'.$climb->id, ['retired' => true])->assertStatus(409);

        $this->assertDatabaseCount('climbs', 1);
        $this->assertDatabaseHas('climbs', ['id' => $climb->id, 'retired_at' => null]);
    }
}
