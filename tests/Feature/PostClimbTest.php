<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostClimbTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_can_be_created_with_an_existing_climb(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create(['grade' => 'V5', 'colour' => 'Blue']);

        $response = $this->actingAs($user)->postJson('/api/posts', [
            'body' => 'Here is the beta for the blue V5!',
            'climb_id' => (string) $climb->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('climb_id', $climb->id)
            ->assertJsonPath('climb.id', $climb->id)
            ->assertJsonPath('climb.grade', 'V5')
            ->assertJsonPath('climb.colour', 'Blue')
            ->assertJsonPath('climb.gym_id', $climb->gym_id);

        $post = Post::findOrFail($response->json('id'));
        $this->assertTrue($post->climb->is($climb));
        $this->assertTrue($climb->posts->contains($post));
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => $climb->id]);
    }

    public function test_posts_can_be_created_with_an_explicitly_null_climb(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/posts', [
            'body' => 'Anyone climbing this weekend?',
            'climb_id' => null,
        ])->assertCreated()
            ->assertJsonPath('climb_id', null)
            ->assertJsonPath('climb', null);

        $this->assertDatabaseHas('posts', ['user_id' => $user->id, 'climb_id' => null]);
    }

    public function test_creating_a_post_rejects_invalid_climb_ids(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach ([999999, 'invalid', 1.5, [1]] as $climbId) {
            $this->postJson('/api/posts', [
                'body' => 'My climbing update.',
                'climb_id' => $climbId,
            ])->assertUnprocessable()->assertJsonValidationErrors('climb_id');
        }

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_authors_can_add_and_change_a_posts_climb_link(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $climb = Climb::factory()->create();
        $replacement = Climb::factory()->create();
        $this->actingAs($user);

        $this->patchJson('/api/posts/'.$post->id, [
            'body' => 'Here is the beta for this climb.',
            'climb_id' => $climb->id,
        ])->assertOk()->assertJsonPath('climb.id', $climb->id);

        $this->patchJson('/api/posts/'.$post->id, [
            'body' => 'Corrected the linked climb.',
            'climb_id' => $replacement->id,
        ])->assertOk()
            ->assertJsonPath('climb_id', $replacement->id)
            ->assertJsonPath('climb.id', $replacement->id);

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => $replacement->id]);
    }

    public function test_text_edits_preserve_the_climb_when_its_id_is_omitted(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($user)->for($climb)->create();

        $this->actingAs($user)->patchJson('/api/posts/'.$post->id, [
            'body' => 'Updated the description only.',
        ])->assertOk()->assertJsonPath('climb.id', $climb->id);

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => $climb->id]);
    }

    public function test_authors_can_remove_a_climb_link_with_null(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($user)->for($climb)->create();

        $this->actingAs($user)->patchJson('/api/posts/'.$post->id, [
            'body' => 'This is now a general climbing update.',
            'climb_id' => null,
        ])->assertOk()
            ->assertJsonPath('climb_id', null)
            ->assertJsonPath('climb', null);

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => null]);
        $this->assertDatabaseHas('climbs', ['id' => $climb->id]);
    }

    public function test_invalid_climb_edits_leave_the_post_unchanged(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($user)->for($climb)->create(['body' => 'Original climbing update.']);
        $this->actingAs($user);

        foreach ([999999, 'invalid', 1.5, [1]] as $climbId) {
            $this->patchJson('/api/posts/'.$post->id, [
                'body' => 'Attempted update.',
                'climb_id' => $climbId,
            ])->assertUnprocessable()->assertJsonValidationErrors('climb_id');
        }

        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'body' => 'Original climbing update.',
            'climb_id' => $climb->id,
        ]);
    }

    public function test_other_users_cannot_change_a_posts_climb(): void
    {
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($climb)->create();
        $replacement = Climb::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)->patchJson('/api/posts/'.$post->id, [
            'body' => 'Attempted update.',
            'climb_id' => $replacement->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => $climb->id]);
    }

    public function test_deleting_a_climb_keeps_its_posts_comments_and_likes(): void
    {
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($climb)->create();
        $comment = Comment::factory()->for($post)->create();
        $like = Like::factory()->for($post)->create();

        $climb->delete();

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'climb_id' => null]);
        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('likes', ['id' => $like->id]);
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.climb', null);
    }

    public function test_deleting_a_post_does_not_delete_the_climb(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($user)->for($climb)->create();

        $this->actingAs($user)->deleteJson('/api/posts/'.$post->id)->assertNoContent();

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertDatabaseHas('climbs', ['id' => $climb->id]);
    }

    public function test_the_feed_includes_climb_details_and_general_posts(): void
    {
        $climb = Climb::factory()->create(['grade' => 'V3', 'colour' => 'Green']);
        $generalPost = Post::factory()->create(['created_at' => now()->subDay()]);
        $linkedPost = Post::factory()->for($climb)->create(['created_at' => now()]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $linkedPost->id)
            ->assertJsonPath('data.0.climb_id', $climb->id)
            ->assertJsonPath('data.0.climb.grade', 'V3')
            ->assertJsonPath('data.0.climb.colour', 'Green')
            ->assertJsonPath('data.1.id', $generalPost->id)
            ->assertJsonPath('data.1.climb_id', null)
            ->assertJsonPath('data.1.climb', null);
    }
}
