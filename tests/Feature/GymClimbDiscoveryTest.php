<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Gym;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GymClimbDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_gym_search_combines_name_city_and_owner_filters_and_returns_counts(): void
    {
        $owner = User::factory()->create();
        $gym = Gym::factory()->hasAttached($owner, relationship: 'owners')->create(['name' => 'Granite Wall', 'city' => 'Leeds']);
        Gym::factory()->hasAttached($owner, relationship: 'owners')->create(['name' => 'Granite Centre', 'city' => 'York']);
        Gym::factory()->create(['name' => 'Granite Leeds', 'city' => 'Leeds']);
        Climb::factory()->for($gym)->create();
        Climb::factory()->for($gym)->create(['retired_at' => now()]);
        $gym->followers()->attach($owner);

        $this->getJson('/api/gyms?q=granite&city=leeds&owner_id='.$owner->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $gym->id)
            ->assertJsonPath('data.0.climbs_count', 2)->assertJsonPath('data.0.active_climbs_count', 1)
            ->assertJsonPath('data.0.followers_count', 1);

        $this->getJson('/api/gyms/'.$gym->id)->assertOk()
            ->assertJsonPath('name', 'Granite Wall')->assertJsonPath('owner_id', $owner->id)
            ->assertJsonPath('active_climbs_count', 1)
            ->assertJsonPath('owners.0.id', $owner->id)->assertJsonMissingPath('owners.0.email');
    }

    public function test_gym_discovery_is_paginated_and_keeps_search_parameters(): void
    {
        foreach (range(1, 21) as $number) {
            Gym::factory()->create(['name' => sprintf('Wall %02d', $number)]);
        }

        $response = $this->getJson('/api/gyms?q=Wall')->assertOk()
            ->assertJsonCount(20, 'data')->assertJsonPath('total', 21)->assertJsonPath('data.0.name', 'Wall 01');

        $this->assertStringContainsString('q=Wall', $response->json('next_page_url'));
        $this->getJson('/api/gyms?q=Wall&page=2')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Wall 21');
    }

    public function test_public_climb_search_filters_by_gym_grade_system_colour_and_active_status(): void
    {
        $gym = Gym::factory()->create(['name' => 'Slab Lab']);
        $filters = ['grade' => 'V4', 'grade_system' => 'V-scale', 'colour' => 'Blue'];
        $climb = Climb::factory()->for($gym)->create($filters);
        Post::factory()->for($climb)->create();
        Climb::factory()->for($gym)->create(array_merge($filters, ['grade' => 'V5']));
        Climb::factory()->for($gym)->create(array_merge($filters, ['colour' => 'Red']));
        Climb::factory()->for($gym)->create(array_merge($filters, ['grade_system' => 'Another system']));
        Climb::factory()->for($gym)->create(array_merge($filters, ['retired_at' => now()]));
        Climb::factory()->create($filters);

        $this->getJson('/api/climbs?gym_id='.$gym->id.'&grade=V4&grade_system=V-scale&colour=Blue')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $climb->id)
            ->assertJsonPath('data.0.gym.name', 'Slab Lab')->assertJsonPath('data.0.posts_count', 1);

        $this->getJson('/api/climbs/'.$climb->id)->assertOk()
            ->assertJsonPath('gym.id', $gym->id)->assertJsonPath('posts_count', 1)->assertJsonPath('ascents_count', 0);
    }

    #[DataProvider('climbStatuses')]
    public function test_global_and_gym_climb_lists_support_retirement_filters(string $status, int $expectedCount): void
    {
        $gym = Gym::factory()->create();
        Climb::factory()->for($gym)->create();
        Climb::factory()->for($gym)->create(['retired_at' => now()]);

        $this->getJson('/api/climbs?status='.$status)->assertOk()->assertJsonCount($expectedCount, 'data');
        $this->getJson('/api/gyms/'.$gym->id.'/climbs?status='.$status)
            ->assertOk()->assertJsonCount($expectedCount, 'data');
    }

    public static function climbStatuses(): array
    {
        return [
            'active' => ['active', 1],
            'retired' => ['retired', 1],
            'all' => ['all', 2],
        ];
    }

    public function test_a_nested_climb_list_cannot_be_redirected_to_another_gym_by_a_query_parameter(): void
    {
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();
        $climb = Climb::factory()->for($gym)->create(['grade' => 'V3']);
        Climb::factory()->for($gym)->create(['grade' => 'V6']);
        Climb::factory()->for($otherGym)->create(['grade' => 'V3']);

        $this->getJson('/api/gyms/'.$gym->id.'/climbs?grade=V3&gym_id='.$otherGym->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $climb->id);
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_discovery_filters_return_422(string $url, string $field): void
    {
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidFilters(): array
    {
        return [
            'array search' => ['/api/gyms?q[]=unexpected', 'q'],
            'invalid gym id' => ['/api/climbs?gym_id=wrong', 'gym_id'],
            'unknown status' => ['/api/climbs?status=unknown', 'status'],
        ];
    }

    public function test_missing_gym_and_climb_details_return_404(): void
    {
        $this->getJson('/api/gyms/999999')->assertNotFound();
        $this->getJson('/api/climbs/999999')->assertNotFound();
    }
}
