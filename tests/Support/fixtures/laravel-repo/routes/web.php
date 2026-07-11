<?php

use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::get('/posts', [PostController::class, 'index'])->middleware('auth');

Route::prefix('admin')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/dashboard', [PostController::class, 'dashboard']);
    Route::post('/posts', [PostController::class, 'store']);
});

Route::get('/ping', function () {
    return 'pong';
});

Route::controller(PostController::class)->group(function () {
    Route::get('/latest', 'latest');
});

Route::resource('photos', PhotoController::class);
