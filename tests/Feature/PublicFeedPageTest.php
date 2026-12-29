<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PublicFeedPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_open_the_community_feed_and_see_a_published_post(): void
    {
        $post = Post::factory()->create();

        $this->withoutVite()->get('/')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('PublicFeed')
                ->where('posts.data.0.id', $post->id)
                ->where('posts.data.0.body', $post->body)
        );
    }
}
