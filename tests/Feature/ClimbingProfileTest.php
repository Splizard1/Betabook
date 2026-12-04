<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClimbingProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_an_empty_climbing_profile(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'New Climber', 'email' => 'new@example.test',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $member = User::where('email', 'new@example.test')->sole();
        $this->assertDatabaseHas('profiles', ['user_id' => $member->id, 'bio' => null]);
        Notification::assertSentToOnce($member, VerifyEmail::class);
    }

    public function test_members_can_fill_in_a_missing_profile_without_changing_identity_or_permissions(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($member)->patch(route('profile.climbing.update'), [
            'bio' => 'Usually found on the slab.',
            'climbing_grade' => 'V4',
            'climbing_since' => '2020-01-01',
            'user_id' => $other->id, 'role_id' => 999, 'email' => 'forged@example.test',
            'profile_picture_path' => '../../.env',
        ])->assertRedirect(route('profile.edit').'#climbing-profile');

        $this->assertDatabaseHas('profiles', [
            'user_id' => $member->id, 'bio' => 'Usually found on the slab.',
            'climbing_grade' => 'V4', 'climbing_since' => '2020-01-01 00:00:00', 'profile_picture_path' => null,
        ]);
        $this->assertSame($member->email, $member->fresh()->email);
        $this->assertSame('climber', $member->fresh()->role->name);
        $this->assertNull($other->fresh()->profile);
    }

    public function test_members_can_update_their_existing_profile(): void
    {
        $profile = Profile::factory()->create();

        $this->actingAs($profile->user)->patch(route('profile.climbing.update'), [
            'bio' => 'A new project.', 'climbing_grade' => '6b',
        ])->assertRedirect(route('profile.edit').'#climbing-profile');

        $this->assertDatabaseCount('profiles', 1);
        $this->assertSame('A new project.', $profile->fresh()->bio);
        $this->assertSame('6b', $profile->fresh()->climbing_grade);
    }

    public function test_members_can_replace_and_remove_their_avatar(): void
    {
        Storage::fake('local');
        $profile = Profile::factory()->create(['profile_picture_path' => 'avatars/old.jpg']);
        Storage::disk('local')->put('avatars/old.jpg', 'old photo');

        $this->actingAs($profile->user)->post(route('profile.climbing.update'), [
            '_method' => 'PATCH', 'avatar' => UploadedFile::fake()->image('climber.jpg'),
        ])->assertRedirect(route('profile.edit').'#climbing-profile');

        $newPath = $profile->fresh()->profile_picture_path;
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('local')->assertMissing('avatars/old.jpg');

        $this->patch(route('profile.climbing.update'), ['remove_avatar' => true])->assertRedirect(route('profile.edit').'#climbing-profile');

        $this->assertNull($profile->fresh()->profile_picture_path);
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_invalid_profile_fields_are_rejected(): void
    {
        $this->freezeTime();
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('profile.climbing.update'), [
            'bio' => str_repeat('a', 1001), 'climbing_grade' => str_repeat('V', 21),
            'climbing_since' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrorsIn('climbingProfile', ['bio', 'climbing_grade', 'climbing_since']);

        $this->assertDatabaseCount('profiles', 0);
    }

    public function test_unsafe_or_oversized_avatars_are_rejected(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('profile.climbing.update'), [
            '_method' => 'PATCH',
            'avatar' => UploadedFile::fake()->create('unsafe.svg', 1, 'image/svg+xml'),
        ])->assertSessionHasErrorsIn('climbingProfile', ['avatar']);
        $this->post(route('profile.climbing.update'), [
            '_method' => 'PATCH',
            'avatar' => UploadedFile::fake()->image('large.jpg')->size(2049),
        ])->assertSessionHasErrorsIn('climbingProfile', ['avatar']);

        $this->assertDatabaseCount('profiles', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_verified_members_can_view_another_members_avatar(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('climber.jpg')->store('avatars', 'local');
        $profile = Profile::factory()->create(['profile_picture_path' => $path]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get(route('members.avatar', $profile->user))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_account_deletion_cleans_up_its_media_without_deleting_other_members_files(): void
    {
        Storage::fake('local');
        $profile = Profile::factory()->create(['profile_picture_path' => 'avatars/mine.jpg']);
        Post::factory()->for($profile->user)->create(['video_path' => 'posts/mine.mp4']);
        Storage::disk('local')->put('avatars/mine.jpg', 'avatar');
        Storage::disk('local')->put('posts/mine.mp4', 'video');
        Storage::disk('local')->put('posts/someone-else.mp4', 'another video');

        $this->actingAs($profile->user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        Storage::disk('local')->assertMissing(['avatars/mine.jpg', 'posts/mine.mp4']);
        Storage::disk('local')->assertExists('posts/someone-else.mp4');
        $this->assertModelMissing($profile);
    }
}
