<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocialFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_feed_shows_member_posts_counts_and_escaped_content(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->has(Profile::factory())->create();
        $post = Post::factory()->for($author)->create(['body' => '<script>alert("unsafe")</script>']);
        Like::factory()->for($viewer)->for($post)->create();
        Comment::factory()->for($author)->for($post)->create();

        $response = $this->actingAs($viewer)->get('/dashboard');

        $response->assertOk()->assertSee($author->name)->assertSee($post->body)
            ->assertDontSee($post->body, escape: false)
            ->assertSee('aria-pressed="true"', escape: false)
            ->assertSee('1 comment')
            ->assertViewHas('posts', fn ($posts): bool => $posts->first()->likes_count === 1 && $posts->first()->comments_count === 1);
    }

    #[DataProvider('feedFilters')]
    public function test_feed_filters_show_the_expected_posts(string $filter, array $expected, array $absent): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create();
        Post::factory()->for($viewer)->create(['body' => 'My slab project']);
        Post::factory()->for($author)->create(['body' => 'Community question']);
        Post::factory()->for($author)->create(['body' => 'A heel-hook beta clip', 'video_path' => 'posts/beta.mp4']);

        $response = $this->actingAs($viewer)->get('/dashboard?feed='.$filter);

        $response->assertOk();
        foreach ($expected as $body) {
            $response->assertSee($body);
        }
        foreach ($absent as $body) {
            $response->assertDontSee($body);
        }
    }

    public static function feedFilters(): array
    {
        return [
            'community' => ['community', ['My slab project', 'Community question', 'A heel-hook beta clip'], []],
            'beta clips' => ['beta', ['A heel-hook beta clip'], ['My slab project', 'Community question']],
            'my posts' => ['mine', ['My slab project'], ['Community question', 'A heel-hook beta clip']],
        ];
    }

    public function test_feed_is_paginated_with_newest_posts_first(): void
    {
        $viewer = User::factory()->create();
        $posts = Post::factory()->count(11)->for($viewer)->create();

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()->assertViewHas('posts', fn ($page): bool => $page->count() === 10 && $page->total() === 11 && $page->first()->is($posts->last()));
        $this->get('/dashboard?page=2')
            ->assertOk()->assertViewHas('posts', fn ($page): bool => $page->count() === 1 && $page->first()->is($posts->first()));
    }

    public function test_unknown_feed_filters_are_rejected(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->getJson('/dashboard?feed=unknown')
            ->assertUnprocessable()->assertJsonValidationErrors('feed');
    }

    public function test_member_profile_shows_only_that_members_posts_and_keeps_email_private(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->has(Profile::factory()->state(['bio' => '<script>unsafe bio</script>', 'climbing_grade' => 'V5']))->create();
        Post::factory()->for($member)->create(['body' => 'My first outdoor send']);
        Post::factory()->for($viewer)->create(['body' => 'Someone elses private draft-free post']);

        $response = $this->actingAs($viewer)->get(route('members.show', $member));

        $response->assertOk()->assertSee($member->name)->assertSee('V5')
            ->assertSee('My first outdoor send')
            ->assertSee('<script>unsafe bio</script>')
            ->assertDontSee('<script>unsafe bio</script>', escape: false)
            ->assertDontSee($member->email)
            ->assertDontSee('Someone elses private draft-free post');
    }
}
