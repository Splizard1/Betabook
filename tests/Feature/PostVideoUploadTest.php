<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\PostMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PostVideoUploadTest extends TestCase
{
    use DatabaseMigrations;

    public function test_short_videos_are_inspected_listed_in_feeds_and_cleaned_up(): void
    {
        Storage::fake('public');
        $directory = storage_path('framework/testing/video-upload-'.Str::uuid());
        File::ensureDirectoryExists($directory);

        try {
            foreach ([60, 61] as $seconds) {
                $result = Process::timeout(15)->run([
                    'ffmpeg', '-v', 'error',
                    '-f', 'lavfi', '-i', 'color=c=black:s=32x32:r=1',
                    '-t', (string) $seconds,
                    '-an', '-c:v', 'libx264', '-preset', 'ultrafast',
                    '-pix_fmt', 'yuv420p', '-movflags', '+faststart',
                    '-y', $directory.'/'.$seconds.'.mp4',
                ]);

                $this->assertTrue($result->successful(), $result->errorOutput());
            }

            $user = User::factory()->create();
            $climb = Climb::factory()->create();

            $response = $this->actingAs($user)->post('/api/posts', [
                'body' => 'A one-minute clip of this climb.',
                'climb_id' => $climb->id,
                'photos' => [UploadedFile::fake()->image('cover.jpg')],
                'video' => new UploadedFile($directory.'/60.mp4', 'send.mp4', 'video/mp4', null, true),
            ], ['Accept' => 'application/json']);

            $response->assertCreated()
                ->assertJsonCount(2, 'media')
                ->assertJsonPath('media.0.type', 'image')
                ->assertJsonPath('media.1.type', 'video')
                ->assertJsonPath('media.1.mime_type', 'video/mp4');
            $this->assertEquals(60.0, $response->json('media.1.duration_seconds'));

            $postId = $response->json('id');
            $paths = PostMedia::where('post_id', $postId)->orderBy('position')->pluck('path')->all();
            Storage::disk('public')->assertExists($paths);

            $this->getJson('/api/posts')->assertOk()
                ->assertJsonPath('data.0.media.1.url', $response->json('media.1.url'));
            $this->getJson('/api/climbs/'.$climb->id.'/posts')->assertOk()
                ->assertJsonPath('data.0.media.1.type', 'video');

            $this->post('/api/posts', [
                'body' => 'This clip is too long.',
                'video' => new UploadedFile($directory.'/61.mp4', 'long.mp4', 'video/mp4', null, true),
                'duration_seconds' => 1,
            ], ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.video.0', 'Videos must be 60 seconds or shorter.');

            $this->post('/api/posts', [
                'body' => 'This is not a readable video.',
                'video' => UploadedFile::fake()->create('broken.mp4', 1, 'video/mp4'),
            ], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('video');

            $this->post('/api/posts', [
                'body' => 'This file is too large.',
                'video' => UploadedFile::fake()->create('large.mp4', 51201, 'video/mp4'),
            ], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('video');

            $this->assertDatabaseCount('posts', 1);
            $this->assertDatabaseCount('post_media', 2);

            $this->deleteJson('/api/posts/'.$postId)->assertNoContent();
            Storage::disk('public')->assertMissing($paths);
            $this->assertDatabaseCount('post_media', 0);
            $this->assertSame([], Storage::disk('public')->allFiles('posts'));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
