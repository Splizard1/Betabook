<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagePostTest extends TestCase
{
    use RefreshDatabase;

    public function test_authors_can_edit_their_posts_without_losing_comments_or_likes(): void
    {
        $user = User::factory()->create(['name' => 'Maya Climber']);
        $post = Post::factory()->for($user)->create([
            'body' => 'Original climbing update.',
            'created_at' => now()->subDay(),
        ]);
        $comment = Comment::factory()->for($post)->create();
        $like = Like::factory()->for($post)->create();

        $this->actingAs($user)->patchJson('/api/posts/'.$post->id, [
            'body' => 'Updated climbing beta!',
        ])->assertOk()
            ->assertJsonPath('id', $post->id)
            ->assertJsonPath('body', 'Updated climbing beta!')
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('user.name', 'Maya Climber')
            ->assertJsonPath('likes_count', 1)
            ->assertJsonPath('comments_count', 1)
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Updated climbing beta!']);
        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('likes', ['id' => $like->id]);
        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Updated climbing beta!')
            ->assertJsonPath('data.0.created_at', $post->created_at->toISOString());
    }

    public function test_deleting_your_post_removes_its_comments_and_likes_only(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        Comment::factory()->count(2)->for($post)->create();
        Like::factory()->count(2)->for($post)->create();

        $otherPost = Post::factory()->create();
        $otherComment = Comment::factory()->for($otherPost)->create();
        $otherLike = Like::factory()->for($otherPost)->create();

        $this->actingAs($user)->deleteJson('/api/posts/'.$post->id)->assertNoContent();

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('comments', ['post_id' => $post->id]);
        $this->assertDatabaseMissing('likes', ['post_id' => $post->id]);
        $this->assertDatabaseHas('posts', ['id' => $otherPost->id]);
        $this->assertDatabaseHas('comments', ['id' => $otherComment->id]);
        $this->assertDatabaseHas('likes', ['id' => $otherLike->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherPost->id);
        $this->getJson('/api/posts/'.$post->id.'/comments')->assertNotFound();
    }

    public function test_other_users_cannot_edit_or_delete_a_post(): void
    {
        $post = Post::factory()->create(['body' => 'Original climbing update.']);
        $comment = Comment::factory()->for($post)->create();
        $like = Like::factory()->for($post)->create();
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser);

        $this->patchJson('/api/posts/'.$post->id, [
            'body' => 'Changed by someone else.',
            'user_id' => $otherUser->id,
        ])->assertForbidden();
        $this->deleteJson('/api/posts/'.$post->id)->assertForbidden();

        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'user_id' => $post->user_id,
            'body' => 'Original climbing update.',
        ]);
        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('likes', ['id' => $like->id]);
    }

    public function test_guests_cannot_edit_or_delete_posts(): void
    {
        $post = Post::factory()->create(['body' => 'Original climbing update.']);

        $this->patchJson('/api/posts/'.$post->id, ['body' => 'Updated climbing beta!'])
            ->assertUnauthorized();
        $this->deleteJson('/api/posts/'.$post->id)->assertUnauthorized();

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Original climbing update.']);
    }

    public function test_missing_posts_cannot_be_edited_or_deleted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->patchJson('/api/posts/999999', ['body' => 'Updated climbing beta!'])->assertNotFound();
        $this->deleteJson('/api/posts/999999')->assertNotFound();

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_invalid_edits_leave_the_original_post_unchanged(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create(['body' => 'Original climbing update.']);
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
            $this->patchJson('/api/posts/'.$post->id, $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Original climbing update.']);
    }

    public function test_an_edited_post_can_contain_up_to_five_thousand_characters(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create();
        $body = str_repeat('a', 5000);

        $this->actingAs($user)->patchJson('/api/posts/'.$post->id, ['body' => $body])
            ->assertOk()->assertJsonPath('body', $body);

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => $body]);
    }

    public function test_text_edits_cannot_change_the_author_media_path_or_creation_date(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create([
            'image_path' => 'posts/original.jpg',
            'created_at' => now()->subDay(),
        ]);
        $otherUser = User::factory()->create();

        $this->actingAs($user)->patchJson('/api/posts/'.$post->id, [
            'body' => 'Updated climbing beta!',
            'user_id' => $otherUser->id,
            'image_path' => 'posts/another-image.jpg',
            'created_at' => now()->addDay()->toISOString(),
        ])->assertOk()
            ->assertJsonPath('body', 'Updated climbing beta!')
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('image_path', 'posts/original.jpg')
            ->assertJsonPath('created_at', $post->created_at->toISOString());

        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'user_id' => $user->id,
            'image_path' => 'posts/original.jpg',
            'body' => 'Updated climbing beta!',
        ]);
    }
}
