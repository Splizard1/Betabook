<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ClimbController;
use App\Http\Controllers\ClimbPostController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GymClimbController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\GymFollowController;
use App\Http\Controllers\GymPostController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostLikeController;
use App\Http\Controllers\UserFollowController;
use App\Http\Controllers\UserPostController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

Route::apiResource('gyms', GymController::class)->only(['index', 'show']);
Route::apiResource('climbs', ClimbController::class)->only(['index', 'show']);

Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
    Route::post('/gyms', [GymController::class, 'store'])->name('gyms.store');
    Route::patch('/gyms/{gym}', [GymController::class, 'update'])->name('gyms.update');
    Route::post('/gyms/{gym}/climbs', [ClimbController::class, 'store'])->name('gyms.climbs.store');
    Route::patch('/climbs/{climb}', [ClimbController::class, 'update'])->name('climbs.update');
});
Route::get('/feed', [FeedController::class, 'index'])->middleware('auth:sanctum');

Route::get('/climbs/{climb}/posts', [ClimbPostController::class, 'index']);
Route::get('/gyms/{gym}/climbs', [GymClimbController::class, 'index']);
Route::get('/gyms/{gym}/posts', [GymPostController::class, 'index']);

Route::get('/posts', [PostController::class, 'index']);
Route::post('/posts', [PostController::class, 'store'])->middleware('auth:sanctum');
Route::patch('/posts/{post}', [PostController::class, 'update'])->middleware('auth:sanctum');
Route::delete('/posts/{post}', [PostController::class, 'destroy'])->middleware('auth:sanctum');
Route::get('/posts/{post}/comments', [PostCommentController::class, 'index']);
Route::post('/posts/{post}/comments', [PostCommentController::class, 'store'])->middleware('auth:sanctum');
Route::patch('/posts/{post}/comments/{comment}', [PostCommentController::class, 'update'])
    ->middleware('auth:sanctum')
    ->scopeBindings();
Route::delete('/posts/{post}/comments/{comment}', [PostCommentController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->scopeBindings();
Route::post('/posts/{post}/likes', [PostLikeController::class, 'store'])->middleware('auth:sanctum');
Route::delete('/posts/{post}/likes', [PostLikeController::class, 'destroy'])->middleware('auth:sanctum');

Route::get('/user', [AccountController::class, 'show'])->middleware('auth:sanctum');
Route::patch('/user', [AccountController::class, 'update'])->middleware(['auth:sanctum', 'throttle:6,1']);
Route::patch('/profile', [UserProfileController::class, 'update'])->middleware('auth:sanctum');

Route::get('/users/{user}/follow', [UserFollowController::class, 'show'])->middleware('auth:sanctum');
Route::get('/users/{user}', [UserProfileController::class, 'show']);
Route::get('/users/{user}/posts', [UserPostController::class, 'index']);
Route::post('/users/{user}/follow', [UserFollowController::class, 'store'])->middleware('auth:sanctum');
Route::delete('/users/{user}/follow', [UserFollowController::class, 'destroy'])->middleware('auth:sanctum');

Route::get('/gyms/{gym}/follow', [GymFollowController::class, 'show'])->middleware('auth:sanctum');
Route::post('/gyms/{gym}/follow', [GymFollowController::class, 'store'])->middleware('auth:sanctum');
Route::delete('/gyms/{gym}/follow', [GymFollowController::class, 'destroy'])->middleware('auth:sanctum');
