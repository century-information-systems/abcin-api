<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

// Public — no account needed yet.
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('otp/verify', [AuthController::class, 'verifyOtp']);
    Route::post('otp/resend', [AuthController::class, 'resendOtp']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
    Route::get('google/redirect', [AuthController::class, 'googleRedirect']);
    Route::post('google/callback', [AuthController::class, 'googleCallback']);
});

// Authenticated — ABCIN's outer auth group. M11 may layer on a
// 'role:<role>' middleware per-route (Spatie) the same way elra-api-v2
// layers ->middleware('admin') on top of this group, once a route needs
// restricting to specific roles.
Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::patch('password', [AuthController::class, 'changePassword']);
});
