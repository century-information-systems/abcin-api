<?php

declare(strict_types=1);

use App\Http\Controllers\Api\LeaderController;
use Illuminate\Support\Facades\Route;

// CR-13 — ABCIN's leadership page. Public, published-only read; Content
// Manager CRUD lives under admin/leaders, gated by LeaderPolicy::manage.
Route::get('leaders', [LeaderController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('admin/leaders')->group(function () {
    Route::get('/', [LeaderController::class, 'adminIndex']);
    Route::post('/', [LeaderController::class, 'store']);
    Route::patch('reorder', [LeaderController::class, 'reorder']);
    Route::patch('{leader}', [LeaderController::class, 'update']);
    Route::delete('{leader}', [LeaderController::class, 'destroy']);
    Route::post('{leader}/publish', [LeaderController::class, 'publish']);
    Route::post('{leader}/unpublish', [LeaderController::class, 'unpublish']);
});
