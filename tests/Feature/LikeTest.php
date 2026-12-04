<?php

namespace Tests\Feature;

use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_liking_is_idempotent_and_ignores_a_forged_user_id(): void
    {
        $member = User::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($member)->from('/dashboard')
            ->post(route('posts.likes.store', $post), ['user_id' => $post->user_id])->assertRedirect('/dashboard');
        $this->post(route('posts.likes.store', $post))->assertRedirect('/dashboard');

        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $member->id]);
    }

    public function test_unliking_removes_only_the_current_members_like(): void
    {
        $member = User::factory()->create();
        $post = Post::factory()->create();
        $ownLike = Like::factory()->for($member)->for($post)->create();
        $otherLike = Like::factory()->for($post->user)->for($post)->create();

        $this->actingAs($member)->from('/dashboard')->delete(route('posts.likes.destroy', $post), [
            'user_id' => $post->user_id,
        ])->assertRedirect('/dashboard');
        $this->delete(route('posts.likes.destroy', $post))->assertRedirect('/dashboard');

        $this->assertModelMissing($ownLike);
        $this->assertModelExists($otherLike);
        $this->assertDatabaseCount('likes', 1);
    }

    public function test_guests_and_unverified_members_cannot_like_posts(): void
    {
        $post = Post::factory()->create();
        $this->post(route('posts.likes.store', $post))->assertRedirect(route('login'));
        $member = User::factory()->unverified()->create();

        $this->actingAs($member)->post(route('posts.likes.store', $post))->assertRedirect(route('verification.notice'));

        $this->assertDatabaseCount('likes', 0);
    }
}
