<?php

declare(strict_types=1);

use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// User Management — Super Admin only. Access rules live in App\Policies\UserPolicy.
Route::middleware('auth:sanctum')->prefix('users')->group(function () {
    Route::get('/', [UserController::class, 'index']);
    Route::patch('{user}/role', [UserController::class, 'updateRole']);
    Route::post('{user}/suspend', [UserController::class, 'suspend']);
    Route::post('{user}/reactivate', [UserController::class, 'reactivate']);
    Route::post('{user}/force-password-reset', [UserController::class, 'forcePasswordReset']);
});
