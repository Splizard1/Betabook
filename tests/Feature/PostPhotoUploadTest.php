<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\PostMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostPhotoUploadTest extends TestCase
{
    use DatabaseMigrations;

    public function test_photo_upload_validation_feed_urls_and_deletion_cleanup(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $climb = Climb::factory()->create();

        $response = $this->actingAs($user)->post('/api/posts', [
            'body' => 'Photo beta for this climb.',
            'climb_id' => $climb->id,
            'photos' => [
                UploadedFile::fake()->image('send.jpg'),
                UploadedFile::fake()->image('beta.png'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonCount(2, 'media')
            ->assertJsonPath('media.0.type', 'image')
            ->assertJsonPath('media.0.position', 0)
            ->assertJsonPath('media.1.position', 1)
            ->assertJsonMissingPath('media.0.path')
            ->assertJsonMissingPath('media.0.disk');

        $postId = $response->json('id');
        $paths = PostMedia::where('post_id', $postId)->orderBy('position')->pluck('path')->all();
        $this->assertCount(2, $paths);
        Storage::disk('public')->assertExists($paths);
        $this->assertSame(Storage::disk('public')->url($paths[0]), $response->json('media.0.url'));

        $this->getJson('/api/posts')->assertOk()
            ->assertJsonPath('data.0.media.0.url', $response->json('media.0.url'));
        $this->getJson('/api/climbs/'.$climb->id.'/posts')->assertOk()
            ->assertJsonPath('data.0.media.1.url', $response->json('media.1.url'));

        $this->actingAs($otherUser)->deleteJson('/api/posts/'.$postId)->assertForbidden();
        Storage::disk('public')->assertExists($paths);

        $this->actingAs($user)->deleteJson('/api/posts/'.$postId)->assertNoContent();
        Storage::disk('public')->assertMissing($paths);
        $this->assertDatabaseMissing('posts', ['id' => $postId]);
        $this->assertDatabaseCount('post_media', 0);

        $this->post('/api/posts', [
            'body' => 'Invalid upload.',
            'photos' => [UploadedFile::fake()->create('script.php', 1, 'application/x-php')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos.0');

        $this->post('/api/posts', [
            'body' => 'Oversized upload.',
            'photos' => [UploadedFile::fake()->image('large.jpg')->size(5121)],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos.0');

        $this->post('/api/posts', [
            'body' => 'Too many photos.',
            'photos' => array_map(fn ($index) => UploadedFile::fake()->image('photo-'.$index.'.jpg'), range(1, 6)),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos');

        $this->assertDatabaseCount('posts', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('posts'));
    }
}
