<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CombinedApplicationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_api_photos_appear_on_the_dashboard_and_can_be_deleted_from_the_website(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/api/posts', [
            'body' => 'Photo beta shared through the API.',
            'photos' => [UploadedFile::fake()->image('send.jpg')],
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $post = Post::findOrFail($response->json('id'));
        $media = $post->media()->firstOrFail();
        $this->get('/dashboard')->assertOk()->assertSee($post->body)->assertSee($media->url);
        $this->get(route('posts.show', $post))->assertOk()->assertSee($media->url);

        $this->delete(route('posts.destroy', $post))->assertRedirect(route('dashboard'));

        $this->assertModelMissing($post);
        Storage::disk('public')->assertMissing($media->path);
    }

    public function test_the_beta_filter_includes_videos_created_by_the_api(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->for($user)->create(['body' => 'API beta video']);
        $media = new PostMedia;
        $media->type = 'video';
        $media->disk = 'public';
        $media->path = 'posts/'.$post->id.'/beta.mp4';
        $media->mime_type = 'video/mp4';
        $media->size = 100;
        $media->duration_seconds = 12;
        $media->position = 0;
        $post->media()->save($media);
        Post::factory()->create(['body' => 'A text-only post']);

        $this->actingAs($user)->get('/dashboard?feed=beta')
            ->assertOk()->assertSee('API beta video')->assertSee($media->url)
            ->assertDontSee('A text-only post');
    }

    public function test_website_posts_can_be_edited_and_deleted_through_the_api(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/posts', [
            'body' => 'Shared from the website.',
            'media' => UploadedFile::fake()->image('send.jpg'),
        ])->assertRedirect(route('dashboard'));

        $post = $user->posts()->sole();
        Storage::disk('local')->assertExists($post->image_path);
        $this->getJson('/api/posts')->assertOk()->assertJsonPath('data.0.body', $post->body);
        $this->patchJson('/api/posts/'.$post->id, ['body' => 'Updated using the API.'])->assertOk();
        $this->get('/dashboard')->assertOk()->assertSee('Updated using the API.');

        $this->deleteJson('/api/posts/'.$post->id)->assertNoContent();

        $this->assertModelMissing($post);
        Storage::disk('local')->assertMissing($post->image_path);
    }

    public function test_account_deletion_cleans_up_api_uploads_and_preserves_other_members_uploads(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        foreach ([$user, $otherUser] as $author) {
            $this->actingAs($author)->post('/api/posts', [
                'body' => 'My climbing photo.',
                'photos' => [UploadedFile::fake()->image('beta.jpg')],
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $ownedMedia = $user->posts()->sole()->media()->sole();
        $otherMedia = $otherUser->posts()->sole()->media()->sole();

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertModelMissing($user);
        $this->assertModelExists($otherUser);
        Storage::disk('public')->assertMissing($ownedMedia->path);
        Storage::disk('public')->assertExists($otherMedia->path);
    }

    public function test_reset_emails_open_the_breeze_reset_form_when_using_the_builtin_website(): void
    {
        Notification::fake();
        config(['app.frontend_url' => config('app.url')]);
        $user = User::factory()->create(['email' => 'climber+reset@example.test']);

        $this->postJson('/forgot-password', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->get($notification->toMail($user)->actionUrl)
                ->assertOk()->assertViewIs('auth.reset-password');

            return true;
        });
    }

    public function test_an_avatar_uploaded_on_the_website_is_accessible_from_the_profile_api(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile/climbing', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ])->assertSessionHasNoErrors();

        $response = $this->getJson('/api/users/'.$user->id)->assertOk();

        $response->assertJsonPath('profile_picture_url', route('members.avatar', $user));
        $this->get($response->json('profile_picture_url'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }
}
