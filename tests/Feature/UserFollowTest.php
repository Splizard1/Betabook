<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserFollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_following_status_counts_and_unfollowing_are_scoped_to_the_signed_in_user(): void
    {
        [$alice, $bob, $carol] = User::factory()->count(3)->create()->all();
        $url = '/api/users/'.$bob->id.'/follow';

        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url)->assertUnauthorized();
        $this->deleteJson($url)->assertUnauthorized();

        $this->actingAs($alice)->getJson($url)->assertOk()->assertExactJson([
            'following' => false,
            'followers_count' => 0,
            'following_count' => 0,
        ]);

        $this->postJson($url, [
            'follower_id' => $carol->id,
            'followed_id' => $alice->id,
        ])->assertCreated()->assertExactJson([
            'following' => true,
            'followers_count' => 1,
            'following_count' => 0,
        ]);

        $this->assertDatabaseHas('follows', ['follower_id' => $alice->id, 'followed_id' => $bob->id]);
        $this->assertDatabaseMissing('follows', ['follower_id' => $carol->id, 'followed_id' => $alice->id]);
        $this->postJson($url)->assertOk()->assertJsonPath('followers_count', 1);
        $this->assertDatabaseCount('follows', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('following', true);
        $this->getJson('/api/user')->assertOk()
            ->assertJsonPath('following_count', 1)
            ->assertJsonPath('followers_count', 0);

        $this->postJson('/api/users/'.$alice->id.'/follow')
            ->assertUnprocessable()->assertJsonValidationErrors('user');

        $this->actingAs($carol)->postJson($url)->assertCreated();
        $this->actingAs($bob)->postJson('/api/users/'.$alice->id.'/follow')->assertCreated();

        $this->actingAs($alice)->deleteJson($url, ['follower_id' => $carol->id])
            ->assertOk()->assertExactJson([
                'following' => false,
                'followers_count' => 1,
                'following_count' => 1,
            ]);

        $this->assertDatabaseMissing('follows', ['follower_id' => $alice->id, 'followed_id' => $bob->id]);
        $this->assertDatabaseHas('follows', ['follower_id' => $carol->id, 'followed_id' => $bob->id]);
        $this->assertDatabaseHas('follows', ['follower_id' => $bob->id, 'followed_id' => $alice->id]);
        $this->deleteJson($url)->assertOk()->assertJsonPath('following', false);
        $this->assertDatabaseCount('follows', 2);
        $this->getJson('/api/user')->assertOk()
            ->assertJsonPath('following_count', 0)
            ->assertJsonPath('followers_count', 1);

        $this->postJson('/api/users/999999/follow')->assertNotFound();
    }
}
