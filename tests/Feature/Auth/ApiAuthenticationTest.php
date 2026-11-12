<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_the_current_user(): void
    {
        $this->get('/api/user')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticated_users_can_read_their_details_without_passwords(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_csrf_cookie_can_be_requested(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_frontend_origin_can_send_credentialed_requests(): void
    {
        $this->withHeader('Origin', config('app.frontend_url'))->getJson('/api/user')
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', config('app.frontend_url'))
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_unverified_users_are_blocked_by_the_verified_middleware(): void
    {
        Route::get('/api/verified-test', fn () => response()->noContent())
            ->middleware(['auth:sanctum', 'verified']);

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->getJson('/api/verified-test')
            ->assertStatus(409)
            ->assertJson(['message' => 'Your email address is not verified.']);

        $user->markEmailAsVerified();

        $this->getJson('/api/verified-test')->assertNoContent();
    }
}
