<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_can_create_their_missing_profile_and_read_it_publicly(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->patchJson('/api/profile', [
            'bio' => 'Working on footwork and slab.',
            'climbing_grade' => 'V4',
            'climbing_since' => '2023-06-01',
        ])->assertOk()->assertJsonPath('id', $user->id)
            ->assertJsonPath('bio', 'Working on footwork and slab.')
            ->assertJsonPath('climbing_grade', 'V4')->assertJsonPath('climbing_since', '2023-06-01')
            ->assertJsonMissingPath('email')->assertJsonMissingPath('profile_picture_path');

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'bio' => 'Working on footwork and slab.',
            'climbing_grade' => 'V4',
        ]);
        $this->getJson('/api/users/'.$user->id)->assertOk()->assertJsonPath('climbing_since', '2023-06-01');
        $this->assertSame('2023-06-01', $user->profile()->sole()->climbing_since->toDateString());
    }

    public function test_partial_profile_updates_preserve_unspecified_fields(): void
    {
        $user = User::factory()->create();
        $profile = Profile::factory()->for($user)->create([
            'bio' => 'My original climbing bio.',
            'climbing_grade' => 'V3',
            'climbing_since' => '2020-01-15',
        ]);

        $this->actingAs($user)->patchJson('/api/profile', ['climbing_grade' => 'V5'])
            ->assertOk()->assertJsonPath('bio', 'My original climbing bio.')
            ->assertJsonPath('climbing_grade', 'V5')->assertJsonPath('climbing_since', '2020-01-15');

        $this->assertDatabaseHas('profiles', ['id' => $profile->id, 'bio' => $profile->bio, 'climbing_grade' => 'V5']);
        $this->assertDatabaseCount('profiles', 1);
    }

    public function test_optional_profile_fields_can_be_cleared(): void
    {
        $user = User::factory()->create();
        Profile::factory()->for($user)->create();

        $this->actingAs($user)->patchJson('/api/profile', [
            'bio' => null,
            'climbing_grade' => null,
            'climbing_since' => null,
        ])->assertOk()->assertJsonPath('bio', null)->assertJsonPath('climbing_grade', null)
            ->assertJsonPath('climbing_since', null);

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'bio' => null,
            'climbing_grade' => null,
            'climbing_since' => null,
        ]);
    }

    public function test_profile_updates_cannot_target_another_member_or_assign_a_photo_path(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherProfile = Profile::factory()->for($otherUser)->create();

        $this->actingAs($user)->patchJson('/api/profile', [
            'bio' => 'Only my own bio changes.',
            'id' => $otherProfile->id,
            'user_id' => $otherUser->id,
            'profile_picture_path' => 'avatars/someone-else.jpg',
            'role_id' => 999999,
            'name' => 'A forged account name',
        ])->assertOk()->assertJsonPath('id', $user->id)->assertJsonPath('profile_picture_url', null);

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'bio' => 'Only my own bio changes.', 'profile_picture_path' => null]);
        $this->assertDatabaseHas('profiles', ['id' => $otherProfile->id, 'user_id' => $otherUser->id, 'bio' => $otherProfile->bio]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name]);
    }

    #[DataProvider('invalidProfileFields')]
    public function test_invalid_profile_fields_return_422_without_changing_the_profile(string $field, mixed $value): void
    {
        $user = User::factory()->create();
        $profile = Profile::factory()->for($user)->create(['bio' => 'Original bio']);

        $this->actingAs($user)->patchJson('/api/profile', [
            $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseHas('profiles', [
            'id' => $profile->id,
            'bio' => 'Original bio',
            'climbing_grade' => $profile->climbing_grade,
        ]);
    }

    public static function invalidProfileFields(): array
    {
        return [
            'long bio' => ['bio', str_repeat('a', 1001)],
            'non-string bio' => ['bio', ['unexpected']],
            'long grade' => ['climbing_grade', str_repeat('a', 21)],
            'non-string grade' => ['climbing_grade', 123],
            'invalid date' => ['climbing_since', 'not-a-date'],
            'impossible date' => ['climbing_since', '2020-02-31'],
            'future date' => ['climbing_since', '2099-01-01'],
            'invalid removal flag' => ['remove_avatar', 'not-a-boolean'],
        ];
    }

    public function test_a_profile_photo_can_be_uploaded_using_a_multipart_method_override(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/api/profile', [
            '_method' => 'PATCH',
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $path = $user->profile()->sole()->profile_picture_path;
        Storage::disk('public')->assertExists($path);
        $response->assertJsonPath('profile_picture_url', Storage::disk('public')->url($path))
            ->assertJsonMissingPath('profile_picture_path');
        $this->getJson('/api/users/'.$user->id)->assertOk()
            ->assertJsonPath('profile_picture_url', $response->json('profile_picture_url'));
    }

    public function test_replacing_a_photo_deletes_the_previous_file_and_preserves_other_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $previousPath = UploadedFile::fake()->image('previous.jpg')->store('avatars/'.$user->id, 'public');
        Profile::factory()->for($user)->create(['profile_picture_path' => $previousPath]);
        Storage::disk('public')->put('avatars/another-member.jpg', 'another member photo');

        $this->actingAs($user)->patch('/api/profile', [
            'avatar' => UploadedFile::fake()->image('replacement.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $newPath = $user->profile()->sole()->profile_picture_path;
        $this->assertNotSame($previousPath, $newPath);
        Storage::disk('public')->assertExists([$newPath, 'avatars/another-member.jpg']);
        Storage::disk('public')->assertMissing($previousPath);
    }

    public function test_removing_a_photo_clears_its_url_and_deletes_only_that_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = UploadedFile::fake()->image('avatar.jpg')->store('avatars/'.$user->id, 'public');
        Profile::factory()->for($user)->create(['profile_picture_path' => $path]);
        Storage::disk('public')->put('avatars/another-member.jpg', 'another member photo');

        $this->actingAs($user)->patchJson('/api/profile', ['remove_avatar' => true])
            ->assertOk()->assertJsonPath('profile_picture_url', null);

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'profile_picture_path' => null]);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertExists('avatars/another-member.jpg');
    }

    public function test_uploading_and_removing_a_photo_in_one_request_is_rejected_with_422(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/api/profile', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
            'remove_avatar' => true,
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->assertDatabaseCount('profiles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[DataProvider('invalidPhotoTypes')]
    public function test_unsupported_profile_photos_are_rejected_with_422(string $filename, string $mimeType): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/api/profile', [
            'avatar' => UploadedFile::fake()->create($filename, 1, $mimeType),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->assertDatabaseCount('profiles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function invalidPhotoTypes(): array
    {
        return [
            'executable' => ['avatar.php', 'application/x-php'],
            'svg' => ['avatar.svg', 'image/svg+xml'],
            'gif' => ['avatar.gif', 'image/gif'],
        ];
    }

    public function test_oversized_photos_are_rejected_with_422_and_preserve_the_previous_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = UploadedFile::fake()->image('previous.jpg')->store('avatars/'.$user->id, 'public');
        Profile::factory()->for($user)->create(['profile_picture_path' => $path]);

        $this->actingAs($user)->patch('/api/profile', [
            'avatar' => UploadedFile::fake()->image('large.jpg')->size(2049),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'profile_picture_path' => $path]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_failed_photo_storage_returns_500_and_preserves_the_previous_profile(): void
    {
        $disk = Storage::fake('public');
        $user = User::factory()->create();
        $path = UploadedFile::fake()->image('previous.jpg')->store('avatars/'.$user->id, 'public');
        Profile::factory()->for($user)->create(['bio' => 'Original bio', 'profile_picture_path' => $path]);
        $failedDisk = Mockery::mock(FilesystemAdapter::class);
        $failedDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($failedDisk);

        $this->actingAs($user)->patch('/api/profile', [
            'bio' => 'Must not be saved',
            'avatar' => UploadedFile::fake()->image('replacement.jpg'),
        ], ['Accept' => 'application/json'])->assertInternalServerError();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'bio' => 'Original bio', 'profile_picture_path' => $path]);
        $disk->assertExists($path);
    }

    public function test_failed_profile_persistence_cleans_up_the_new_upload_and_preserves_the_old_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = UploadedFile::fake()->image('previous.jpg')->store('avatars/'.$user->id, 'public');
        Profile::factory()->for($user)->create(['bio' => 'Original bio', 'profile_picture_path' => $path]);
        Profile::saving(static function (Profile $profile): void {
            throw new RuntimeException('Simulated persistence failure.');
        });

        try {
            $this->actingAs($user)->patch('/api/profile', [
                'bio' => 'Must not be saved',
                'avatar' => UploadedFile::fake()->image('replacement.jpg'),
            ], ['Accept' => 'application/json'])->assertInternalServerError();
        } finally {
            Profile::flushEventListeners();
        }

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'bio' => 'Original bio', 'profile_picture_path' => $path]);
        Storage::disk('public')->assertExists($path);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_guests_cannot_update_profiles_or_upload_photos_and_receive_401(): void
    {
        Storage::fake('public');

        $this->patch('/api/profile', [
            'bio' => 'Anonymous bio',
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ], ['Accept' => 'application/json'])->assertUnauthorized();

        $this->assertDatabaseCount('profiles', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
