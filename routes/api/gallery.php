<?php

declare(strict_types=1);

use App\Http\Controllers\Api\GalleryController;
use Illuminate\Support\Facades\Route;

// Photo gallery — public, published-only reads feed the gallery page and
// the landing page's gallery strip; admin/gallery is the Content Manager's
// CRUD (GalleryImagePolicy::manage).
Route::get('gallery', [GalleryController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('admin/gallery')->group(function () {
    Route::get('/', [GalleryController::class, 'adminIndex']);
    Route::post('/', [GalleryController::class, 'store']);
    Route::post('batch', [GalleryController::class, 'storeBatch']);
    Route::patch('reorder', [GalleryController::class, 'reorder']);
    Route::post('{galleryImage}', [GalleryController::class, 'update']); // multipart _method=PATCH
    Route::patch('{galleryImage}', [GalleryController::class, 'update']);
    Route::delete('{galleryImage}', [GalleryController::class, 'destroy']);
    Route::post('{galleryImage}/publish', [GalleryController::class, 'publish']);
    Route::post('{galleryImage}/unpublish', [GalleryController::class, 'unpublish']);
});
