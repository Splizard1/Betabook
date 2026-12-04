<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_authors_can_edit_their_own_comments(): void
    {
        $user = User::factory()->create(['name' => 'Maya Climber']);
        $comment = Comment::factory()->for($user)->create(['body' => 'Original comment.']);

        $this->actingAs($user)->patchJson('/api/posts/'.$comment->post_id.'/comments/'.$comment->id, [
            'body' => 'Updated climbing beta.',
        ])->assertOk()
            ->assertJsonPath('id', $comment->id)
            ->assertJsonPath('body', 'Updated climbing beta.')
            ->assertJsonPath('user.name', 'Maya Climber')
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Updated climbing beta.']);
        $this->getJson('/api/posts/'.$comment->post_id.'/comments')
            ->assertOk()->assertJsonPath('data.0.body', 'Updated climbing beta.');
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.comments_count', 1);
    }

    public function test_authors_can_delete_their_comments_and_update_the_feed_count(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($post)->for($user)->create();
        $otherComment = Comment::factory()->for($post)->create();

        $this->actingAs($user)->deleteJson('/api/posts/'.$post->id.'/comments/'.$comment->id)
            ->assertNoContent();

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('comments', ['id' => $otherComment->id]);
        $this->assertDatabaseHas('posts', ['id' => $post->id]);
        $this->getJson('/api/posts/'.$post->id.'/comments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherComment->id);
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.comments_count', 1);
    }

    public function test_post_owners_cannot_edit_or_delete_someone_elses_comment(): void
    {
        $postOwner = User::factory()->create();
        $post = Post::factory()->for($postOwner)->create();
        $comment = Comment::factory()->for($post)->create(['body' => 'Original comment.']);
        $this->actingAs($postOwner);

        $this->patchJson('/api/posts/'.$post->id.'/comments/'.$comment->id, [
            'body' => 'Changed by the post owner.',
            'user_id' => $postOwner->id,
        ])->assertForbidden();
        $this->deleteJson('/api/posts/'.$post->id.'/comments/'.$comment->id)->assertForbidden();

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'user_id' => $comment->user_id,
            'body' => 'Original comment.',
        ]);
    }

    public function test_guests_cannot_edit_or_delete_comments(): void
    {
        $comment = Comment::factory()->create(['body' => 'Original comment.']);
        $url = '/api/posts/'.$comment->post_id.'/comments/'.$comment->id;

        $this->patchJson($url, ['body' => 'Updated comment.'])->assertUnauthorized();
        $this->deleteJson($url)->assertUnauthorized();

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original comment.']);
    }

    public function test_comments_cannot_be_changed_through_a_different_posts_url(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create(['body' => 'Original comment.']);
        $otherPost = Post::factory()->create();
        $url = '/api/posts/'.$otherPost->id.'/comments/'.$comment->id;
        $this->actingAs($user);

        $this->patchJson($url, ['body' => 'Updated comment.'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'post_id' => $comment->post_id,
            'body' => 'Original comment.',
        ]);
    }

    public function test_missing_posts_and_comments_cannot_be_changed(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create();
        $this->actingAs($user);

        foreach ([
            '/api/posts/'.$comment->post_id.'/comments/999999',
            '/api/posts/999999/comments/'.$comment->id,
        ] as $url) {
            $this->patchJson($url, ['body' => 'Updated comment.'])->assertNotFound();
            $this->deleteJson($url)->assertNotFound();
        }

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_invalid_edits_leave_the_original_comment_unchanged(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create(['body' => 'Original comment.']);
        $this->actingAs($user);

        foreach ([
            [],
            ['body' => null],
            ['body' => ''],
            ['body' => '   '],
            ['body' => 123],
            ['body' => ['invalid']],
            ['body' => str_repeat('a', 5001)],
        ] as $payload) {
            $this->patchJson('/api/posts/'.$comment->post_id.'/comments/'.$comment->id, $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseCount('comments', 1);
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original comment.']);
    }

    public function test_an_edited_comment_can_contain_up_to_five_thousand_characters(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create();
        $body = str_repeat('a', 5000);

        $this->actingAs($user)->patchJson('/api/posts/'.$comment->post_id.'/comments/'.$comment->id, [
            'body' => $body,
        ])->assertOk()->assertJsonPath('body', $body);

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => $body]);
    }

    public function test_edits_cannot_transfer_a_comment_to_another_user_or_post(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->for($user)->create();
        $otherUser = User::factory()->create();
        $otherPost = Post::factory()->create();

        $this->actingAs($user)->patchJson('/api/posts/'.$comment->post_id.'/comments/'.$comment->id, [
            'body' => 'Updated comment.',
            'user_id' => $otherUser->id,
            'post_id' => $otherPost->id,
        ])->assertOk()
            ->assertJsonPath('body', 'Updated comment.')
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('post_id', $comment->post_id);

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'user_id' => $user->id,
            'post_id' => $comment->post_id,
            'body' => 'Updated comment.',
        ]);
    }
}
