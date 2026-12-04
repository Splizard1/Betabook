<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShowPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_open_a_post_with_its_author_climb_media_and_counts(): void
    {
        Storage::fake('public');
        $author = User::factory()->create(['name' => 'Maya Climber']);
        $climb = Climb::factory()->create(['grade' => 'V5', 'grade_system' => 'V-scale', 'colour' => 'Blue']);
        $post = Post::factory()->for($author)->for($climb)->create(['body' => 'Beta for the blue V5.']);
        Like::factory()->count(2)->for($post)->create();
        Comment::factory()->count(3)->for($post)->create();

        $video = new PostMedia;
        $video->type = 'video';
        $video->disk = 'public';
        $video->path = 'posts/'.$post->id.'/beta.mp4';
        $video->mime_type = 'video/mp4';
        $video->size = 2048;
        $video->duration_seconds = 12.5;
        $video->position = 1;
        $post->media()->save($video);

        $photo = new PostMedia;
        $photo->type = 'image';
        $photo->disk = 'public';
        $photo->path = 'posts/'.$post->id.'/foothold.jpg';
        $photo->mime_type = 'image/jpeg';
        $photo->size = 1024;
        $photo->position = 0;
        $post->media()->save($photo);

        $this->getJson('/api/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('id', $post->id)
            ->assertJsonPath('body', 'Beta for the blue V5.')
            ->assertJsonPath('created_at', $post->created_at->toISOString())
            ->assertJsonPath('user_id', $author->id)
            ->assertJsonPath('user.id', $author->id)
            ->assertJsonPath('user.name', 'Maya Climber')
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token')
            ->assertJsonPath('climb_id', $climb->id)
            ->assertJsonPath('climb.id', $climb->id)
            ->assertJsonPath('climb.gym_id', $climb->gym_id)
            ->assertJsonPath('climb.grade', 'V5')
            ->assertJsonPath('climb.grade_system', 'V-scale')
            ->assertJsonPath('climb.colour', 'Blue')
            ->assertJsonCount(2, 'media')
            ->assertJsonPath('media.0.id', $photo->id)
            ->assertJsonPath('media.0.type', 'image')
            ->assertJsonPath('media.0.url', Storage::disk('public')->url($photo->path))
            ->assertJsonMissingPath('media.0.disk')
            ->assertJsonMissingPath('media.0.path')
            ->assertJsonPath('media.1.id', $video->id)
            ->assertJsonPath('media.1.type', 'video')
            ->assertJsonPath('media.1.duration_seconds', 12.5)
            ->assertJsonPath('media.1.url', Storage::disk('public')->url($video->path))
            ->assertJsonMissingPath('media.1.disk')
            ->assertJsonMissingPath('media.1.path')
            ->assertJsonPath('likes_count', 2)
            ->assertJsonPath('comments_count', 3)
            ->assertJsonMissingPath('comments');
    }

    public function test_unverified_members_can_open_another_members_post_without_a_climb_or_media(): void
    {
        $post = Post::factory()->create();
        $viewer = User::factory()->unverified()->create();

        $this->actingAs($viewer)->getJson('/api/posts/'.$post->id)
            ->assertOk()
            ->assertJsonPath('id', $post->id)
            ->assertJsonPath('climb_id', null)
            ->assertJsonPath('climb', null)
            ->assertJsonPath('media', [])
            ->assertJsonPath('likes_count', 0)
            ->assertJsonPath('comments_count', 0);
    }

    public function test_missing_posts_return_a_json_404_even_without_an_accept_header(): void
    {
        $this->get('/api/posts/999999')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }
}
