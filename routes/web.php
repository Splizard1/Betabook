<?php

use App\Http\Controllers\ClimbingProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MemberAvatarController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostLikeController;
use App\Http\Controllers\PostMediaController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::resource('posts', PostController::class)->only(['store', 'show', 'destroy']);
    Route::get('/posts/{post}/media', PostMediaController::class)->name('posts.media');
    Route::post('/posts/{post}/comments', [PostCommentController::class, 'store'])->name('posts.comments.store');
    Route::delete('/posts/{post}/comments/{comment}', [PostCommentController::class, 'destroy'])
        ->scopeBindings()->name('posts.comments.destroy');
    Route::post('/posts/{post}/likes', [PostLikeController::class, 'store'])->name('posts.likes.store');
    Route::delete('/posts/{post}/likes', [PostLikeController::class, 'destroy'])->name('posts.likes.destroy');
    Route::get('/members/{user}', MemberController::class)->name('members.show');
    Route::get('/members/{user}/avatar', MemberAvatarController::class)->name('members.avatar');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::patch('/profile/climbing', [ClimbingProfileController::class, 'update'])->name('profile.climbing.update');
});

require __DIR__.'/auth.php';
