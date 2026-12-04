<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_only_the_chosen_posts_comments_oldest_first(): void
    {
        $post = Post::factory()->create();
        $author = User::factory()->create(['name' => 'Maya Climber']);
        $newerComment = Comment::factory()->for($post)->for($author)->create([
            'body' => 'Thanks for sharing the beta!',
            'created_at' => now(),
        ]);
        $olderComment = Comment::factory()->for($post)->for($author)->create([
            'body' => 'Nice send!',
            'created_at' => now()->subDay(),
        ]);
        Comment::factory()->create();

        $this->getJson('/api/posts/'.$post->id.'/comments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $olderComment->id)
            ->assertJsonPath('data.0.body', 'Nice send!')
            ->assertJsonPath('data.0.post_id', $post->id)
            ->assertJsonPath('data.0.created_at', $olderComment->created_at->toISOString())
            ->assertJsonPath('data.0.user.id', $author->id)
            ->assertJsonPath('data.0.user.name', 'Maya Climber')
            ->assertJsonPath('data.1.id', $newerComment->id)
            ->assertJsonMissingPath('data.0.user.email')
            ->assertJsonMissingPath('data.0.user.password');
    }

    public function test_a_post_without_comments_returns_an_empty_list_in_the_browser(): void
    {
        $post = Post::factory()->create();

        $this->get('/api/posts/'.$post->id.'/comments')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('data', [])
            ->assertJsonPath('total', 0);
    }

    public function test_comments_are_paginated_with_consistent_order_for_matching_dates(): void
    {
        $post = Post::factory()->create();
        $author = User::factory()->create();
        $comments = Comment::factory()->count(21)->for($post)->for($author)->create([
            'created_at' => now()->startOfSecond(),
        ]);

        $this->getJson('/api/posts/'.$post->id.'/comments')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $comments->first()->id)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 21);

        $this->getJson('/api/posts/'.$post->id.'/comments?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $comments->last()->id)
            ->assertJsonPath('current_page', 2);
    }

    public function test_a_signed_in_user_can_comment_and_update_the_feed_count(): void
    {
        $post = Post::factory()->create();
        $user = User::factory()->create(['name' => 'Maya Climber']);

        $response = $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/comments', [
            'body' => 'Nice send!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('body', 'Nice send!')
            ->assertJsonPath('post_id', $post->id)
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('user.name', 'Maya Climber')
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('comments', [
            'id' => $response->json('id'),
            'post_id' => $post->id,
            'user_id' => $user->id,
            'body' => 'Nice send!',
        ]);

        $this->getJson('/api/posts/'.$post->id.'/comments')
            ->assertOk()->assertJsonPath('data.0.id', $response->json('id'));
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.comments_count', 1);
    }

    public function test_comment_authors_and_posts_cannot_be_overridden_by_the_request_body(): void
    {
        $post = Post::factory()->create();
        $otherPost = Post::factory()->create();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/comments', [
            'body' => 'My comment.',
            'user_id' => $otherUser->id,
            'post_id' => $otherPost->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('post_id', $post->id);

        $this->assertDatabaseHas('comments', [
            'id' => $response->json('id'),
            'user_id' => $user->id,
            'post_id' => $post->id,
        ]);
        $this->assertDatabaseMissing('comments', ['user_id' => $otherUser->id]);
        $this->assertDatabaseMissing('comments', ['post_id' => $otherPost->id]);
    }

    public function test_guests_cannot_create_comments(): void
    {
        $post = Post::factory()->create();

        $this->postJson('/api/posts/'.$post->id.'/comments', ['body' => 'Nice send!'])
            ->assertUnauthorized();

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_invalid_comment_text_is_rejected_without_saving_comments(): void
    {
        $post = Post::factory()->create();
        $user = User::factory()->create();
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
            $this->postJson('/api/posts/'.$post->id.'/comments', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_a_comment_can_contain_up_to_five_thousand_characters(): void
    {
        $post = Post::factory()->create();
        $user = User::factory()->create();
        $body = str_repeat('a', 5000);

        $this->actingAs($user)->postJson('/api/posts/'.$post->id.'/comments', ['body' => $body])
            ->assertCreated()->assertJsonPath('body', $body);

        $this->assertDatabaseHas('comments', ['post_id' => $post->id, 'user_id' => $user->id, 'body' => $body]);
    }

    public function test_missing_posts_cannot_have_comments_read_or_created(): void
    {
        $this->getJson('/api/posts/999999/comments')->assertNotFound();

        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/posts/999999/comments', ['body' => 'Nice send!'])
            ->assertNotFound();

        $this->assertDatabaseCount('comments', 0);
    }
}
