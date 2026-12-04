<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_can_comment_using_only_their_own_identity_and_the_route_post(): void
    {
        $member = User::factory()->create();
        $otherPost = Post::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($member)->post(route('posts.comments.store', $post), [
            'body' => 'Try a higher left foot.',
            'user_id' => $otherPost->user_id,
            'post_id' => $otherPost->id,
        ])->assertRedirect(route('posts.show', $post).'#comments');

        $this->assertDatabaseHas('comments', [
            'user_id' => $member->id, 'post_id' => $post->id, 'body' => 'Try a higher left foot.',
        ]);
        $this->assertDatabaseCount('comments', 1);
    }

    public function test_empty_and_long_comments_are_rejected(): void
    {
        $member = User::factory()->create();
        $post = Post::factory()->create();

        $this->actingAs($member)->post(route('posts.comments.store', $post), ['body' => ''])
            ->assertSessionHasErrorsIn('comment', ['body' => 'Write a comment before sending it.']);
        $this->post(route('posts.comments.store', $post), ['body' => str_repeat('a', 2001)])
            ->assertSessionHasErrorsIn('comment', ['body']);

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_post_discussion_escapes_comments_and_their_author_names(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create(['name' => '<script>unsafe name</script>']);
        $post = Post::factory()->create();
        $comment = Comment::factory()->for($author)->for($post)->create(['body' => '<script>unsafe comment</script>']);

        $this->actingAs($member)->get(route('posts.show', $post))->assertOk()
            ->assertSee($comment->body)->assertDontSee($comment->body, escape: false)
            ->assertSee($author->name)->assertDontSee($author->name, escape: false);
    }

    public function test_authors_can_delete_their_own_comments(): void
    {
        $member = User::factory()->create();
        $comment = Comment::factory()->for($member)->create();

        $this->actingAs($member)->delete(route('posts.comments.destroy', [$comment->post, $comment]))
            ->assertRedirect(route('posts.show', $comment->post).'#comments');

        $this->assertModelMissing($comment);
    }

    public function test_members_cannot_delete_another_members_comment(): void
    {
        $member = User::factory()->create();
        $comment = Comment::factory()->create();

        $this->actingAs($member)->delete(route('posts.comments.destroy', [$comment->post, $comment]))->assertForbidden();

        $this->assertModelExists($comment);
    }

    public function test_comment_binding_rejects_a_comment_from_another_post(): void
    {
        $member = User::factory()->create();
        $comment = Comment::factory()->for($member)->create();
        $differentPost = Post::factory()->create();

        $this->actingAs($member)->delete(route('posts.comments.destroy', [$differentPost, $comment]))->assertNotFound();

        $this->assertModelExists($comment);
    }

    public function test_guests_and_unverified_members_cannot_comment(): void
    {
        $post = Post::factory()->create();
        $this->post(route('posts.comments.store', $post), ['body' => 'Not signed in'])->assertRedirect(route('login'));
        $member = User::factory()->unverified()->create();

        $this->actingAs($member)->post(route('posts.comments.store', $post), ['body' => 'Not verified'])
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseCount('comments', 0);
    }
}
