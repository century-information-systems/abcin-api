<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CoordinatorController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('coordinators')->group(function () {
    Route::get('/', [CoordinatorController::class, 'index']);
    Route::post('/', [CoordinatorController::class, 'store']);
    Route::patch('{coordinator}', [CoordinatorController::class, 'update']);
    Route::delete('{coordinator}', [CoordinatorController::class, 'destroy']);
    Route::post('{coordinator}/message', [CoordinatorController::class, 'message']);
});