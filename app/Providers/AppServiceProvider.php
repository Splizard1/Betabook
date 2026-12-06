<?php

namespace App\Providers;

use App\Models\User;
use App\Services\PostcodeLookup;
use App\Services\PostcodesIoClient;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

// Service provider for application services, including binding the PostcodeLookup interface to its implementation.
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PostcodeLookup::class, PostcodesIoClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::createUrlUsing(fn (User $user): string => URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
                ...(request()->inertia() || request()->routeIs('account.update') ? ['source' => 'web'] : []),
            ],
        ));

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            if (request()->inertia()) {
                return rtrim(config('app.url'), '/').route('password.reset', [
                    'token' => $token,
                    'email' => $notifiable->getEmailForPasswordReset(),
                ], absolute: false);
            }

            return rtrim(config('app.frontend_url'), '/').'/password-reset/'.$token.'?'.http_build_query(
                ['email' => $notifiable->getEmailForPasswordReset()],
                '',
                '&',
                PHP_QUERY_RFC3986,
            );
        });
    }
}
