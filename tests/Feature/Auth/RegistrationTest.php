<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'test@example.com')->sole();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('climber', $user->role->name);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password', $user->password));
        Notification::assertSentToOnce($user, VerifyEmail::class);
    }

    public function test_registration_cannot_assign_a_privileged_role_or_verify_its_own_email(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = Role::where('name', 'admin')->firstOrFail();
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'New Climber',
            'email' => 'climber@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role_id' => $admin->id,
            'email_verified_at' => now()->toDateTimeString(),
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'climber@example.com')->sole();

        $this->assertSame('climber', $user->role->name);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentToOnce($user, VerifyEmail::class);
    }

    public function test_registration_requires_a_name_email_and_password(): void
    {
        Notification::fake();

        $response = $this->from('/register')->post('/register', []);

        $response->assertRedirect('/register')->assertSessionHasErrors([
            'name' => 'The name field is required.',
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    #[DataProvider('invalidRegistrationData')]
    public function test_invalid_registration_is_rejected(array $overrides, array $errors): void
    {
        Notification::fake();

        $response = $this->from('/register')->post('/register', array_replace([
            'name' => 'New Climber',
            'email' => 'climber@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides));

        $response->assertRedirect('/register')->assertSessionHasErrors($errors);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public static function invalidRegistrationData(): array
    {
        return [
            'invalid email' => [
                ['email' => 'not-an-email'],
                ['email' => 'The email field must be a valid email address.'],
            ],
            'uppercase email' => [
                ['email' => 'Climber@example.com'],
                ['email' => 'The email field must be lowercase.'],
            ],
            'short password' => [
                ['password' => 'short', 'password_confirmation' => 'short'],
                ['password' => 'The password field must be at least 8 characters.'],
            ],
            'password confirmation mismatch' => [
                ['password_confirmation' => 'different-password'],
                ['password' => 'The password field confirmation does not match.'],
            ],
            'long name' => [
                ['name' => str_repeat('a', 256)],
                ['name' => 'The name field must not be greater than 255 characters.'],
            ],
        ];
    }

    public function test_registration_rejects_an_email_that_is_already_registered(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $response = $this->from('/register')->post('/register', [
            'name' => 'Another Climber',
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/register')->assertSessionHasErrors([
            'email' => 'The email has already been taken.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();
    }
}
