<?php

declare(strict_types=1);

use App\Http\Controllers\Api\NewsController;
use Illuminate\Support\Facades\Route;

// M8 — News / Content. Public, published-only reads; Content Manager CRUD
// lives under admin/news, gated by NewsArticlePolicy::manage.
Route::get('news', [NewsController::class, 'index']);
Route::get('news/{slug}', [NewsController::class, 'show']);

Route::middleware('auth:sanctum')->prefix('admin/news')->group(function () {
    Route::get('/', [NewsController::class, 'adminIndex']);
    Route::get('{news}', [NewsController::class, 'adminShow']);
    Route::post('/', [NewsController::class, 'store']);
    Route::patch('{news}', [NewsController::class, 'update']);
    Route::delete('{news}', [NewsController::class, 'destroy']);
    Route::post('{news}/publish', [NewsController::class, 'publish']);
    Route::post('{news}/unpublish', [NewsController::class, 'unpublish']);
});
