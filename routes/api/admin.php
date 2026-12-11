<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\TransferWindowController;
use Illuminate\Support\Facades\Route;

// Transfer windows — brought forward from M11 as part of the post-M7 batch.
// Access rules live in App\Policies\TransferWindowPolicy.
Route::middleware('auth:sanctum')->get('admin/dashboard', AdminDashboardController::class);
Route::middleware('auth:sanctum')->prefix('transfer-windows')->group(function () {
    Route::get('/', [TransferWindowController::class, 'index']);
    Route::get('current', [TransferWindowController::class, 'current']);
    Route::post('/', [TransferWindowController::class, 'store']);
    Route::delete('{transferWindow}', [TransferWindowController::class, 'destroy']);
});
