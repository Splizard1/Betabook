<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AscentController;
use App\Http\Controllers\ClimbController;
use App\Http\Controllers\ClimbPostController;
use App\Http\Controllers\CommentLikeController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\GymClimbController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\GymFollowController;
use App\Http\Controllers\GymLayoutController;
use App\Http\Controllers\GymPostController;
use App\Http\Controllers\GymRequestController;
use App\Http\Controllers\NearbyGymController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostLikeController;
use App\Http\Controllers\SavedPostController;
use App\Http\Controllers\UserCommentController;
use App\Http\Controllers\UserFollowController;
use App\Http\Controllers\UserPostController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/gyms/nearby', NearbyGymController::class)->middleware('throttle:30,1');
Route::apiResource('gyms', GymController::class)->only(['index', 'show']);
Route::apiResource('climbs', ClimbController::class)->only(['index', 'show']);
Route::get('/climbs/{climb}/posts', [ClimbPostController::class, 'index']);
Route::get('/gyms/{gym}/climbs', [GymClimbController::class, 'index']);
Route::get('/gyms/{gym}/layout', [GymLayoutController::class, 'show']);
Route::get('/gyms/{gym}/posts', [GymPostController::class, 'index']);
Route::get('/gyms/{gym}/followers', [GymFollowController::class, 'followers']);
Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{post}', [PostController::class, 'show']);
Route::get('/posts/{post}/comments', [PostCommentController::class, 'index']);
Route::get('/users/{user}', [UserProfileController::class, 'show']);
Route::get('/users/{user}/followers', [UserFollowController::class, 'followers']);
Route::get('/users/{user}/following', [UserFollowController::class, 'following']);
Route::get('/users/{user}/posts', [UserPostController::class, 'index']);
Route::get('/users/{user}/comments', [UserCommentController::class, 'index']);

// Authenticated routes
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/notifications/unread', [NotificationController::class, 'unread']);
    Route::get('/saved-posts', [SavedPostController::class, 'index']);
    Route::put('/posts/{post}/save', [SavedPostController::class, 'store']);
    Route::delete('/posts/{post}/save', [SavedPostController::class, 'destroy']);
    Route::apiResource('ascents', AscentController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::post('/climbs/{climb}/ascents', [AscentController::class, 'store'])->name('climbs.ascents.store');
    Route::get('/feed', [FeedController::class, 'index']);
    Route::get('/user', [AccountController::class, 'show']);
    Route::patch('/user', [AccountController::class, 'update'])->middleware('throttle:6,1');
    Route::delete('/user', [AccountController::class, 'destroy'])->middleware('throttle:6,1');
    Route::patch('/profile', [UserProfileController::class, 'update']);
    Route::get('/users/{user}/follow', [UserFollowController::class, 'show']);
    Route::get('/gyms/{gym}/follow', [GymFollowController::class, 'show']);

    Route::middleware('verified')->group(function (): void {
        Route::post('/gyms', [GymRequestController::class, 'store'])->name('gyms.store');
        Route::patch('/gyms/{gym}', [GymController::class, 'update'])->name('gyms.update');
        Route::put('/gyms/{gym}/layout', [GymLayoutController::class, 'update']);
        Route::post('/gyms/{gym}/layout/levels', [GymLayoutController::class, 'addLevel']);
        Route::patch('/gyms/{gym}/layout/climbs/{climb}', [GymLayoutController::class, 'pin'])->whereNumber('climb');
        Route::post('/gyms/{gym}/ownership-requests', [GymRequestController::class, 'claim']);
        Route::post('/gyms/{gym}/ownership-transfers', [GymRequestController::class, 'transfer']);
        Route::get('/gym-requests', [GymRequestController::class, 'index']);
        Route::patch('/gym-requests/{gymRequest}', [GymRequestController::class, 'update'])->whereNumber('gymRequest');
        Route::post('/gyms/{gym}/climbs', [ClimbController::class, 'store'])->name('gyms.climbs.store');
        Route::patch('/climbs/{climb}', [ClimbController::class, 'update'])->name('climbs.update');

        Route::post('/posts', [PostController::class, 'store']);
        Route::patch('/posts/{post}', [PostController::class, 'update']);
        Route::delete('/posts/{post}', [PostController::class, 'destroy']);
        Route::post('/posts/{post}/comments', [PostCommentController::class, 'store']);
        Route::patch('/posts/{post}/comments/{comment}', [PostCommentController::class, 'update'])->scopeBindings();
        Route::delete('/posts/{post}/comments/{comment}', [PostCommentController::class, 'destroy'])->scopeBindings();
        Route::post('/posts/{post}/comments/{comment}/likes', [CommentLikeController::class, 'store'])->scopeBindings();
        Route::delete('/posts/{post}/comments/{comment}/likes', [CommentLikeController::class, 'destroy'])->scopeBindings();
        Route::post('/posts/{post}/likes', [PostLikeController::class, 'store']);
        Route::delete('/posts/{post}/likes', [PostLikeController::class, 'destroy']);
        Route::post('/users/{user}/follow', [UserFollowController::class, 'store']);
        Route::delete('/users/{user}/follow', [UserFollowController::class, 'destroy']);
        Route::post('/gyms/{gym}/follow', [GymFollowController::class, 'store']);
        Route::delete('/gyms/{gym}/follow', [GymFollowController::class, 'destroy']);
    });
});
