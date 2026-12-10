<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CoordinatorController;
use Illuminate\Support\Facades\Route;

// M6 — ABCIN's own coordinator directory. Access rules live in
// App\Policies\CoordinatorPolicy (Super Admin only).
Route::middleware('auth:sanctum')->prefix('coordinators')->group(function () {
    Route::get('/', [CoordinatorController::class, 'index']);
    Route::get('me/report', [CoordinatorController::class, 'myReport']);
    Route::post('/', [CoordinatorController::class, 'store']);
    Route::patch('{coordinator}', [CoordinatorController::class, 'update']);
    Route::delete('{coordinator}', [CoordinatorController::class, 'destroy']);
    Route::post('{coordinator}/message', [CoordinatorController::class, 'message']);
    Route::post('{coordinator}/assign-login', [CoordinatorController::class, 'assignLogin']);
});
