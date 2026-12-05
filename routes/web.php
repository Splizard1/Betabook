<?php

use App\Http\Controllers\PublicFeedController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', PublicFeedController::class)->middleware(HandleInertiaRequests::class)->name('home');
Route::get('/posts/{post}', PublicFeedController::class)
    ->middleware(HandleInertiaRequests::class)
    ->whereNumber('post')
    ->name('posts.show');

Route::get('/members/{member}', function (Request $request, string $member) {
    Inertia::encryptHistory($request->user() !== null);

    return Inertia::render('MemberProfile', ['memberId' => $member]);
})->middleware(HandleInertiaRequests::class)
    ->whereNumber('member')
    ->name('members.show');

require __DIR__.'/auth.php';
