<?php

use App\Http\Controllers\PublicFeedController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicFeedController::class)->middleware(HandleInertiaRequests::class)->name('home');
Route::get('/posts/{post}', PublicFeedController::class)
    ->middleware(HandleInertiaRequests::class)
    ->whereNumber('post')
    ->name('posts.show');

require __DIR__.'/auth.php';
