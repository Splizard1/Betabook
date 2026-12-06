<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;

// Authentication routes 
Route::get('/login', [AuthenticatedSessionController::class, 'create'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('login.create');

Route::get('/register', [RegisteredUserController::class, 'create'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('register.create');

Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('register');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('login');

Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('password.request');

Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('password.email');

Route::get('/password-reset/{token}', [NewPasswordController::class, 'create'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('password.reset');

Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->middleware([HandleInertiaRequests::class, 'guest'])
    ->name('password.store');

Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['auth', 'signed', 'throttle:6,1'])
    ->name('verification.verify');

Route::get('/verify-email', [EmailVerificationNotificationController::class, 'show'])
    ->middleware([HandleInertiaRequests::class, 'auth'])
    ->name('verification.notice');

Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    ->middleware([HandleInertiaRequests::class, 'auth', 'throttle:6,1'])
    ->name('verification.send');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware([HandleInertiaRequests::class, 'auth'])
    ->name('logout');

Route::get('/account/settings', [AccountController::class, 'edit'])
    ->middleware([HandleInertiaRequests::class, 'auth'])
    ->name('account.settings');

Route::patch('/account/settings', [AccountController::class, 'update'])
    ->middleware([HandleInertiaRequests::class, 'auth', 'throttle:6,1'])
    ->name('account.update');

Route::put('/password', [PasswordController::class, 'update'])
    ->middleware([HandleInertiaRequests::class, 'auth'])
    ->name('password.update');
