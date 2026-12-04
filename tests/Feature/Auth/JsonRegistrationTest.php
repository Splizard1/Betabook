<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class JsonRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->postJson('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertNoContent();

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertSame('climber', $user->role->name);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_cannot_assign_a_privileged_role(): void
    {
        Notification::fake();

        $role = new Role;
        $role->name = 'admin';
        $role->save();

        $this->postJson('/register', [
            'name' => 'Climber',
            'email' => 'climber@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role_id' => $role->id,
            'email_verified_at' => now(),
        ])->assertNoContent();

        $user = User::where('email', 'climber@example.test')->firstOrFail();

        $this->assertSame('climber', $user->role->name);
        $this->assertFalse($user->hasVerifiedEmail());
    }

    public function test_registration_rejects_duplicate_emails_and_invalid_passwords(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/register', [
            'name' => 'Climber',
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }
}
