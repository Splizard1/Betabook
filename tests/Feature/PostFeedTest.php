<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_posts_in_newest_first_order_with_author_names(): void
    {
        $author = User::factory()->create(['name' => 'Maya Climber']);
        $olderPost = Post::factory()->for($author)->create([
            'body' => 'Working on a new climb.',
            'created_at' => now()->subDay(),
        ]);
        $newerPost = Post::factory()->for($author)->create([
            'body' => 'Finally sent my project!',
            'created_at' => now(),
        ]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newerPost->id)
            ->assertJsonPath('data.0.body', 'Finally sent my project!')
            ->assertJsonPath('data.0.created_at', $newerPost->created_at->toISOString())
            ->assertJsonPath('data.0.user.id', $author->id)
            ->assertJsonPath('data.0.user.name', 'Maya Climber')
            ->assertJsonPath('data.1.id', $olderPost->id)
            ->assertJsonMissingPath('data.0.user.email')
            ->assertJsonMissingPath('data.0.user.password');
    }

    public function test_an_empty_feed_returns_json_in_the_browser(): void
    {
        $this->get('/api/posts')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('data', [])
            ->assertJsonPath('total', 0);
    }

    public function test_the_feed_includes_each_posts_like_and_comment_counts(): void
    {
        $unlikedPost = Post::factory()->create(['created_at' => now()->subMinute()]);
        $likedPost = Post::factory()->create(['created_at' => now()]);
        Like::factory()->count(2)->for($likedPost)->create();
        Comment::factory()->count(3)->for($likedPost)->create();

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $likedPost->id)
            ->assertJsonPath('data.0.likes_count', 2)
            ->assertJsonPath('data.0.comments_count', 3)
            ->assertJsonPath('data.1.id', $unlikedPost->id)
            ->assertJsonPath('data.1.likes_count', 0)
            ->assertJsonPath('data.1.comments_count', 0);
    }

    public function test_the_feed_has_twenty_posts_per_page_with_consistent_ordering(): void
    {
        $author = User::factory()->create();
        $posts = Post::factory()->count(21)->for($author)->create([
            'created_at' => now()->startOfSecond(),
        ]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.id', $posts->last()->id)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 21);

        $this->getJson('/api/posts?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $posts->first()->id)
            ->assertJsonPath('current_page', 2);
    }
}
