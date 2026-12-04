<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Comment;
use App\Models\Gym;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymFollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_gym_follows_counts_and_related_posts_are_scoped_correctly(): void
    {
        [$alice, $bob] = User::factory()->count(2)->create()->all();
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();
        $climb = Climb::factory()->for($gym)->create();
        $secondClimb = Climb::factory()->for($gym)->create(['retired_at' => now()->subDay()]);
        $otherClimb = Climb::factory()->for($otherGym)->create();
        $olderPost = Post::factory()->for($climb)->create(['created_at' => now()->subDay()]);
        $newerPost = Post::factory()->for($secondClimb)->create(['created_at' => now()]);
        Post::factory()->for($otherClimb)->create();
        Post::factory()->create();
        Like::factory()->for($newerPost)->create();
        Comment::factory()->for($newerPost)->create();

        $this->getJson('/api/gyms/'.$gym->id.'/posts')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('data.0.id', $newerPost->id)
            ->assertJsonPath('data.0.climb.gym_id', $gym->id)
            ->assertJsonPath('data.0.likes_count', 1)
            ->assertJsonPath('data.0.comments_count', 1)
            ->assertJsonPath('data.0.media', [])
            ->assertJsonPath('data.1.id', $olderPost->id);

        $url = '/api/gyms/'.$gym->id.'/follow';
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url)->assertUnauthorized();
        $this->deleteJson($url)->assertUnauthorized();

        $this->actingAs($alice)->getJson($url)->assertOk()
            ->assertExactJson(['following' => false, 'followers_count' => 0]);
        $this->postJson($url, ['user_id' => $bob->id, 'gym_id' => $otherGym->id])
            ->assertCreated()->assertExactJson(['following' => true, 'followers_count' => 1]);
        $this->postJson($url)->assertOk()->assertJsonPath('followers_count', 1);
        $this->assertDatabaseCount('gym_follows', 1);
        $this->assertDatabaseHas('gym_follows', ['user_id' => $alice->id, 'gym_id' => $gym->id]);
        $this->assertDatabaseMissing('gym_follows', ['user_id' => $bob->id, 'gym_id' => $otherGym->id]);

        $this->postJson('/api/gyms/'.$otherGym->id.'/follow')->assertCreated();
        $this->getJson('/api/user')->assertOk()
            ->assertJsonPath('followed_gyms_count', 2)
            ->assertJsonPath('following_count', 0);

        $this->actingAs($bob)->postJson($url)->assertCreated()->assertJsonPath('followers_count', 2);
        $this->actingAs($alice)->deleteJson($url, ['user_id' => $bob->id])
            ->assertOk()->assertExactJson(['following' => false, 'followers_count' => 1]);
        $this->deleteJson($url)->assertOk()->assertJsonPath('followers_count', 1);
        $this->assertDatabaseHas('gym_follows', ['user_id' => $bob->id, 'gym_id' => $gym->id]);
        $this->assertDatabaseHas('gym_follows', ['user_id' => $alice->id, 'gym_id' => $otherGym->id]);
        $this->assertDatabaseMissing('gym_follows', ['user_id' => $alice->id, 'gym_id' => $gym->id]);
        $this->getJson($url)->assertOk()->assertJsonPath('following', false);
        $this->getJson('/api/user')->assertOk()
            ->assertJsonPath('followed_gyms_count', 1)
            ->assertJsonPath('following_count', 0);

        $this->getJson('/api/gyms/999999/posts')->assertNotFound();
        $this->postJson('/api/gyms/999999/follow')->assertNotFound();
    }
}
