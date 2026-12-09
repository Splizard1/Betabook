<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicFeedController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Climb;
use App\Models\Gym;
use App\Models\GymRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', PublicFeedController::class)->middleware(HandleInertiaRequests::class)->name('home');
Route::get('/posts/{post}', PublicFeedController::class)
    ->middleware(HandleInertiaRequests::class)
    ->whereNumber('post')
    ->name('posts.show');

Route::middleware([HandleInertiaRequests::class, 'auth'])->group(function (): void {
    Route::get('/saved', function () {
        Inertia::encryptHistory();

        return Inertia::render('SavedPosts');
    })->name('saved-posts');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
});

Route::get('/members/{member}', function (Request $request, string $member) {
    Inertia::encryptHistory($request->user() !== null);

    return Inertia::render('MemberProfile', ['memberId' => $member]);
})->middleware(HandleInertiaRequests::class)
    ->whereNumber('member')
    ->name('members.show');

Route::get('/climb-log', function (Request $request) {
    $user = $request->user();

    if (! $user) {
        return redirect()->guest(route('login.create'));
    }

    Inertia::encryptHistory();

    return Inertia::render('ClimbLog', [
        'today' => now()->toDateString(),
        'showOnGymLeaderboards' => $user->show_on_gym_leaderboards,
    ]);
})->middleware(HandleInertiaRequests::class)->name('climb-log');

Route::patch('/climb-log/leaderboard', [AccountController::class, 'updateGymLeaderboardPreference'])
    ->middleware([HandleInertiaRequests::class, 'auth'])
    ->name('climb-log.leaderboard.update');

Route::get('/gyms', function (Request $request) {
    Inertia::encryptHistory($request->user() !== null);

    return Inertia::render('GymDiscovery');
})->middleware(HandleInertiaRequests::class)->name('gyms.discovery');

Route::get('/gyms/requests', function (Request $request) {
    $user = $request->user();

    if (! $user) {
        return redirect()->guest(route('login.create'));
    }

    if (! $user->hasVerifiedEmail()) {
        return redirect()->guest(route('verification.notice'));
    }

    Inertia::encryptHistory();

    return Inertia::render('GymRequests', [
        'canReview' => $user->can('review', GymRequest::class),
    ]);
})->middleware(HandleInertiaRequests::class)->name('gyms.requests');

Route::get('/gyms/{gym}', function (Request $request, Gym $gym) {
    $user = $request->user();
    $month = CarbonImmutable::now('Europe/London')->startOfMonth();
    Inertia::encryptHistory($user !== null);
    $gym->loadCount('followers');

    // Return the gym's details, including whether the current user follows it and whether they can edit it.
    return Inertia::render('GymPage', [
        'gym' => [
            ...$gym->only(['id', 'name', 'city', 'address', 'website', 'postcode', 'followers_count']),
            'followed_by_me' => $user !== null && $user->followedGyms()->whereKey($gym->id)->exists(),
        ],
        'canEditGym' => $user?->hasVerifiedEmail() && $user->can('update', $gym),
        'leaderboard' => [
            'month' => $month->format('F Y'),
            'leaders' => $gym->monthlyLeaders($month),
        ],
    ]);
})->middleware(HandleInertiaRequests::class)
    ->whereNumber('gym')
    ->name('gyms.page');

// Show a climb's page, with its details and posts.
Route::get('/climbs/{climb}', function (Request $request, Climb $climb) {
    Inertia::encryptHistory($request->user() !== null);
    $climb->load('gym:'.Climb::TAG_GYM_COLUMNS);

    return Inertia::render('ClimbPage', [
        'climb' => $climb->only(['id', 'grade', 'grade_system', 'colour', 'retired_at', 'gym', 'layout_location']),
        'today' => now()->toDateString(),
    ]);
})->middleware(HandleInertiaRequests::class)
    ->whereNumber('climb')
    ->name('climbs.page');

require __DIR__.'/auth.php';
