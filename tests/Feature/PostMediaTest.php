<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_members_can_view_post_photos(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('wall.jpg')->store('posts', 'local');
        $post = Post::factory()->create(['image_path' => $path]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get(route('posts.media', $post))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_video_responses_support_byte_ranges_for_seeking(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('posts/beta.mp4', '0123456789');
        $post = Post::factory()->create(['video_path' => 'posts/beta.mp4']);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->withHeaders(['Range' => 'bytes=0-3'])->get(route('posts.media', $post))
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/10')->assertHeader('Content-Length', '4');
    }

    public function test_missing_media_returns_not_found(): void
    {
        Storage::fake('local');
        $post = Post::factory()->create(['video_path' => 'posts/missing.mp4']);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get(route('posts.media', $post))->assertNotFound();
    }

    public function test_guests_and_unverified_members_cannot_read_media(): void
    {
        $post = Post::factory()->create(['video_path' => 'posts/beta.mp4']);
        $this->get(route('posts.media', $post))->assertRedirect(route('login'));
        $viewer = User::factory()->unverified()->create();

        $this->actingAs($viewer)->get(route('posts.media', $post))->assertRedirect(route('verification.notice'));
    }
}
