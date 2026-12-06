<?php

use App\Http\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->inertia() || $request->routeIs('account.settings', 'verification.notice') ||
                ($request->routeIs('verification.verify') && $request->query('source') === 'web')) {
                return route('login.create');
            }

            return rtrim(config('app.frontend_url'), '/').'/login';
        });
        $middleware->redirectUsersTo(fn (Request $request) => $request->inertia()
            || $request->routeIs('login.create', 'register.create', 'password.request', 'password.reset')
                ? route('home')
                : rtrim(config('app.frontend_url'), '/').'/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
