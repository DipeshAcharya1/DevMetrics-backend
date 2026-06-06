<?php

use App\Http\Controllers\GitHubAuthController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| DevMetrics API Routes
|--------------------------------------------------------------------------
|
| All routes are stateless and use Sanctum token authentication.
| Public routes handle GitHub OAuth; everything else requires auth.
|
*/

// ── GitHub OAuth (public) ──────────────────────────────────────────────────
Route::prefix('auth/github')->group(function () {
    Route::get('redirect', [GitHubAuthController::class, 'redirect'])
        ->name('github.redirect');

    Route::get('callback', [GitHubAuthController::class, 'callback'])
        ->name('github.callback');
});

// ── Authenticated routes ───────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // Current user
    Route::get('auth/me',     [GitHubAuthController::class, 'me']);
    Route::post('auth/logout',[GitHubAuthController::class, 'logout']);

    // Repositories
    Route::get('repositories',      [RepositoryController::class, 'index']);
    Route::get('repositories/{id}', [RepositoryController::class, 'show']);
    Route::delete('repositories/{id}', [RepositoryController::class, 'destroy']);

    // Metrics
    Route::get('metrics/{repoId}', [MetricsController::class, 'show']);

    // Sync
    Route::post('sync/trigger',          [SyncController::class, 'trigger']);
    Route::get('sync/status/{syncId}',   [SyncController::class, 'status']);
    Route::get('sync/history',           [SyncController::class, 'history']);
});
