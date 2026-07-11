<?php

use App\Http\Controllers\LibraryController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\RunController;
use App\Http\Controllers\RunReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Route-guarding convention (ADR-0002)
|--------------------------------------------------------------------------
| Every application route must sit behind the `auth` middleware so guests are
| redirected to login; only the public entry points below are exempt — the
| marketing `home` page and the passkey `.well-known` discovery endpoint (see
| routes/settings.php). Add new application routes inside an `auth` group and
| enforce owner-only access with a policy extending OwnedResourcePolicy.
*/

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('library', [LibraryController::class, 'index'])->name('library');
    Route::post('repositories', [RepositoryController::class, 'store'])->name('repositories.store');
    Route::post('repositories/{repository}/runs', [RepositoryController::class, 'rerun'])->name('repositories.runs.store');

    Route::get('runs/{run}', [RunController::class, 'show'])->name('runs.show');
    Route::get('runs/{run}/comparison', [RunController::class, 'comparison'])->name('runs.comparison');
    Route::get('runs/{run}/report', [RunReportController::class, 'show'])->name('runs.report');

    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
