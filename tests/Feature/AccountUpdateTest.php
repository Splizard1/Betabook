<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_can_update_their_name_without_changing_email_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at->toISOString();

        $this->actingAs($user)->patchJson('/api/user', ['name' => 'Maya Climber'])
            ->assertOk()->assertJsonPath('name', 'Maya Climber')
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissingPath('password')->assertJsonMissingPath('remember_token');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Maya Climber']);
        $this->assertSame($verifiedAt, $user->fresh()->email_verified_at->toISOString());
        Notification::assertNothingSent();
    }

    public function test_email_changes_require_verification_of_the_new_address(): void
    {
        Notification::fake();
        $this->freezeTime();
        $user = User::factory()->create();
        $oldVerificationUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->patchJson('/api/user', [
            'email' => 'maya+climbing@example.test',
            'current_password' => 'password',
        ])->assertOk()->assertJsonPath('email', 'maya+climbing@example.test')
            ->assertJsonPath('email_verified_at', null)->assertJsonMissingPath('current_password');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'maya+climbing@example.test',
            'email_verified_at' => null,
        ]);
        Notification::assertSentToOnce($user, VerifyEmail::class);
        $this->get($oldVerificationUrl)->assertForbidden();

        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
            $this->get($notification->toMail($user)->actionUrl)->assertRedirect();

            return true;
        });

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_keeping_the_same_email_does_not_require_a_password_or_send_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at->toISOString();

        $this->actingAs($user)->patchJson('/api/user', [
            'name' => 'Updated Climber',
            'email' => $user->email,
        ])->assertOk()->assertJsonPath('name', 'Updated Climber');

        $this->assertSame($verifiedAt, $user->fresh()->email_verified_at->toISOString());
        Notification::assertNothingSent();
    }

    #[DataProvider('invalidEmailChangePasswords')]
    public function test_email_changes_with_missing_or_incorrect_passwords_return_422(array $passwordInput, string $message): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->patchJson('/api/user', array_merge([
            'name' => 'Must not be saved',
            'email' => 'different@example.test',
        ], $passwordInput))->assertUnprocessable()->assertJsonValidationErrors('current_password')
            ->assertJsonPath('errors.current_password.0', $message);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $originalEmail, 'name' => $user->name]);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public static function invalidEmailChangePasswords(): array
    {
        return [
            'missing password' => [[], 'The current password field is required.'],
            'incorrect password' => [['current_password' => 'wrong-password'], 'The password is incorrect.'],
        ];
    }

    public function test_an_email_owned_by_another_member_is_rejected_with_422(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->patchJson('/api/user', [
            'email' => $otherUser->email,
            'current_password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $originalEmail]);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    #[DataProvider('invalidAccountFields')]
    public function test_invalid_account_fields_return_422_without_saving_changes(string $field, mixed $value): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->patchJson('/api/user', [
            $field => $value,
            'current_password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]);
        Notification::assertNothingSent();
    }

    public static function invalidAccountFields(): array
    {
        return [
            'blank name' => ['name', ''],
            'non-string name' => ['name', ['unexpected']],
            'long name' => ['name', str_repeat('a', 256)],
            'blank email' => ['email', null],
            'invalid email' => ['email', 'not-an-email'],
            'uppercase email' => ['email', 'Climber@example.test'],
            'long email' => ['email', str_repeat('a', 250).'@example.test'],
        ];
    }

    public function test_account_updates_cannot_change_another_member_password_role_or_verification(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $otherUser = User::factory()->create();
        $originalPassword = $user->password;
        $originalRole = $user->role_id;

        $this->actingAs($user)->patchJson('/api/user', [
            'name' => 'My own updated name',
            'id' => $otherUser->id,
            'user_id' => $otherUser->id,
            'role_id' => 999999,
            'password' => 'unconfirmed-password',
            'email_verified_at' => now()->toISOString(),
            'remember_token' => 'forged-token',
        ])->assertOk()->assertJsonPath('id', $user->id)->assertJsonPath('email_verified_at', null);

        $updatedUser = $user->fresh();
        $this->assertSame($originalPassword, $updatedUser->password);
        $this->assertSame($originalRole, $updatedUser->role_id);
        $this->assertFalse($updatedUser->hasVerifiedEmail());
        $this->assertDatabaseHas('users', ['id' => $otherUser->id, 'name' => $otherUser->name]);
        Notification::assertNothingSent();
    }

    public function test_members_can_update_accounts_using_a_sanctum_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = $user->createToken('account-editing')->plainTextToken;

        $this->withToken($token)->patchJson('/api/user', [
            'email' => 'token-climber@example.test',
            'current_password' => 'password',
        ])->assertOk()->assertJsonPath('id', $user->id)->assertJsonPath('email', 'token-climber@example.test');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'token-climber@example.test']);
        Notification::assertSentToOnce($user, VerifyEmail::class);
    }

    public function test_guests_cannot_update_accounts_and_receive_401(): void
    {
        $this->patchJson('/api/user', ['name' => 'Anonymous'])->assertUnauthorized();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_repeated_account_updates_are_rate_limited_with_429(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (range(1, 6) as $attempt) {
            $this->patchJson('/api/user', ['name' => 'Climber '.$attempt])->assertOk();
        }

        $this->patchJson('/api/user', ['name' => 'Must not be saved'])->assertTooManyRequests();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Climber 6']);
    }
}
