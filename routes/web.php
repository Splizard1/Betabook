<?php

use App\Http\Controllers\PublicFeedController;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

Route::get('/', PublicFeedController::class)->middleware(Middleware::class)->name('home');

require __DIR__.'/auth.php';
