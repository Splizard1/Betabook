<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_create_posts(): void
    {
        $this->post('/posts', ['body' => 'A first post'])->assertRedirect(route('login'));
        $this->assertDatabaseCount('posts', 0);
    }

    public function test_unverified_members_cannot_create_posts(): void
    {
        $member = User::factory()->unverified()->create();

        $this->actingAs($member)->post('/posts', ['body' => 'A first post'])
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_posts_belong_to_the_signed_in_member_and_ignore_forged_paths(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $response = $this->actingAs($member)->post('/posts', [
            'body' => 'Trust the left foot.',
            'user_id' => $other->id,
            'image_path' => '../../.env',
            'video_path' => '../../.env',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('posts', [
            'body' => 'Trust the left foot.',
            'user_id' => $member->id,
            'image_path' => null,
            'video_path' => null,
        ]);
    }

    public function test_members_can_attach_a_photo(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();

        $response = $this->actingAs($member)->post('/posts', [
            'body' => 'A photo of the sequence.',
            'media' => UploadedFile::fake()->image('wall.jpg'),
        ]);

        $response->assertRedirect(route('dashboard'));
        $post = Post::sole();
        $this->assertNotNull($post->image_path);
        $this->assertNull($post->video_path);
        Storage::disk('local')->assertExists($post->image_path);
    }

    #[DataProvider('videoFormats')]
    public function test_members_can_attach_supported_beta_videos(string $filename, string $mime): void
    {
        Storage::fake('local');
        $member = User::factory()->create();

        $response = $this->actingAs($member)->post('/posts', [
            'body' => 'Here is the heel-hook beta.',
            'media' => UploadedFile::fake()->create($filename, 1024, $mime),
        ]);

        $response->assertRedirect(route('dashboard'));
        $post = Post::sole();
        $this->assertNotNull($post->video_path);
        $this->assertNull($post->image_path);
        Storage::disk('local')->assertExists($post->video_path);
    }

    public static function videoFormats(): array
    {
        return ['MP4' => ['beta.mp4', 'video/mp4'], 'WebM' => ['beta.webm', 'video/webm']];
    }

    public function test_empty_posts_are_rejected(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->from('/dashboard')->post('/posts', ['body' => ''])
            ->assertRedirect('/dashboard')
            ->assertSessionHasErrorsIn('post', ['body' => 'Add a caption, a question, or a little beta before posting.']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_long_posts_are_rejected(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->post('/posts', ['body' => str_repeat('a', 5001)])
            ->assertSessionHasErrorsIn('post', ['body']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_unsupported_attachments_are_rejected(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();

        $this->actingAs($member)->from('/dashboard')->post('/posts', [
            'body' => 'An unsafe attachment.',
            'media' => UploadedFile::fake()->create('script.php', 1, 'application/x-httpd-php'),
        ])->assertSessionHasErrorsIn('post', ['media']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->get('/dashboard')->assertOk()->assertSee('An unsafe attachment.');
    }

    public function test_videos_larger_than_50_megabytes_are_rejected(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();

        $this->actingAs($member)->post('/posts', [
            'body' => 'A large clip.',
            'media' => UploadedFile::fake()->create('beta.mp4', 51201, 'video/mp4'),
        ])->assertSessionHasErrorsIn('post', ['media' => 'Your photo or video must be no larger than 50 MB.']);

        $this->assertDatabaseCount('posts', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_authors_can_delete_posts_with_their_comments_likes_and_media(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();
        $post = Post::factory()->for($member)->create(['image_path' => 'posts/wall.jpg']);
        Storage::disk('local')->put('posts/wall.jpg', 'photo');
        $comment = Comment::factory()->for($member)->for($post)->create();
        $like = Like::factory()->for($member)->for($post)->create();

        $this->actingAs($member)->delete(route('posts.destroy', $post))->assertRedirect(route('dashboard'));

        $this->assertModelMissing($post);
        $this->assertModelMissing($comment);
        $this->assertModelMissing($like);
        Storage::disk('local')->assertMissing('posts/wall.jpg');
    }

    public function test_members_cannot_delete_someone_elses_post_or_media(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();
        $post = Post::factory()->create(['video_path' => 'posts/beta.mp4']);
        Storage::disk('local')->put('posts/beta.mp4', 'video');

        $this->actingAs($member)->delete(route('posts.destroy', $post))->assertForbidden();

        $this->assertModelExists($post);
        Storage::disk('local')->assertExists('posts/beta.mp4');
    }
}
