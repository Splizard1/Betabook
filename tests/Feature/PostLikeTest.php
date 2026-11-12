<?php

namespace Tests\Feature;

use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostLikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_user_can_like_a_post_and_update_its_feed_count(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/likes')
            ->assertCreated()
            ->assertExactJson(['liked' => true, 'likes_count' => 1]);

        $this->assertDatabaseHas('likes', ['user_id' => $user->id, 'post_id' => $post->id]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('data.0.likes_count', 1);
    }

    public function test_liking_a_post_twice_keeps_a_single_like(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/posts/'.$post->id.'/likes')->assertCreated();
        $this->postJson('/api/posts/'.$post->id.'/likes')
            ->assertOk()
            ->assertExactJson(['liked' => true, 'likes_count' => 1]);

        $this->assertDatabaseCount('likes', 1);
    }

    public function test_users_can_like_the_same_post_and_unlike_only_their_own_like(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($otherUser)->postJson('/api/posts/'.$post->id.'/likes')->assertCreated();
        $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/likes')
            ->assertCreated()
            ->assertJsonPath('likes_count', 2);

        $this->deleteJson('/api/posts/'.$post->id.'/likes')
            ->assertOk()
            ->assertExactJson(['liked' => false, 'likes_count' => 1]);

        $this->assertDatabaseMissing('likes', ['user_id' => $user->id, 'post_id' => $post->id]);
        $this->assertDatabaseHas('likes', ['user_id' => $otherUser->id, 'post_id' => $post->id]);

        $this->deleteJson('/api/posts/'.$post->id.'/likes')
            ->assertOk()
            ->assertExactJson(['liked' => false, 'likes_count' => 1]);

        $this->assertDatabaseCount('likes', 1);

        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.likes_count', 1);
    }

    public function test_unliking_a_post_without_a_like_is_safe(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($user)->deleteJson('/api/posts/'.$post->id.'/likes')
            ->assertOk()
            ->assertExactJson(['liked' => false, 'likes_count' => 0]);

        $this->assertDatabaseCount('likes', 0);
    }

    public function test_supplied_user_ids_cannot_like_or_unlike_as_someone_else(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $post = Post::factory()->create();
        Like::factory()->for($post)->for($otherUser)->create();

        $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/likes', [
            'user_id' => $otherUser->id,
        ])->assertCreated()->assertJsonPath('likes_count', 2);

        $this->assertDatabaseHas('likes', ['user_id' => $user->id, 'post_id' => $post->id]);

        $this->deleteJson('/api/posts/'.$post->id.'/likes', [
            'user_id' => $otherUser->id,
        ])->assertOk()->assertExactJson(['liked' => false, 'likes_count' => 1]);

        $this->assertDatabaseHas('likes', ['user_id' => $otherUser->id, 'post_id' => $post->id]);
        $this->assertDatabaseMissing('likes', ['user_id' => $user->id, 'post_id' => $post->id]);
    }

    public function test_guests_cannot_like_or_unlike_posts(): void
    {
        $like = Like::factory()->create();

        $this->postJson('/api/posts/'.$like->post_id.'/likes')->assertUnauthorized();
        $this->deleteJson('/api/posts/'.$like->post_id.'/likes')->assertUnauthorized();

        $this->assertDatabaseHas('likes', ['id' => $like->id]);
        $this->assertDatabaseCount('likes', 1);
    }

    public function test_missing_posts_cannot_be_liked_or_unliked(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/posts/999999/likes')->assertNotFound();
        $this->deleteJson('/api/posts/999999/likes')->assertNotFound();

        $this->assertDatabaseCount('likes', 0);
    }
}
