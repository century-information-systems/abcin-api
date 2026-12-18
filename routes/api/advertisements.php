<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdvertisementController;
use Illuminate\Support\Facades\Route;

// Paid adverts — the public read returns only adverts that are live right
// now, grouped by placement; admin/advertisements is the Content Manager /
// Super Admin CRUD (AdvertisementPolicy::manage).
Route::get('advertisements', [AdvertisementController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('admin/advertisements')->group(function () {
    Route::get('placements', [AdvertisementController::class, 'placements']);
    Route::get('/', [AdvertisementController::class, 'adminIndex']);
    Route::post('/', [AdvertisementController::class, 'store']);
    Route::post('{advertisement}', [AdvertisementController::class, 'update']); // multipart _method=PATCH
    Route::patch('{advertisement}', [AdvertisementController::class, 'update']);
    Route::delete('{advertisement}', [AdvertisementController::class, 'destroy']);
    Route::post('{advertisement}/pause', [AdvertisementController::class, 'pause']);
    Route::post('{advertisement}/resume', [AdvertisementController::class, 'resume']);
});
