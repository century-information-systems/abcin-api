<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PlayerController;
use Illuminate\Support\Facades\Route;

// M4 — Players. Self-registration is POST /auth/register with type=player.
// Access rules live in App\Policies\PlayerPolicy.
Route::middleware('auth:sanctum')->prefix('players')->group(function () {
    Route::get('/', [PlayerController::class, 'index']);
    Route::get('{player}', [PlayerController::class, 'show']);
    Route::patch('{player}', [PlayerController::class, 'update']);
    Route::post('{player}/approve', [PlayerController::class, 'approve']);
    Route::post('{player}/suspend', [PlayerController::class, 'suspend']);
    Route::post('{player}/memberships', [PlayerController::class, 'requestMembership']);
});
