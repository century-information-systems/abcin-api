<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PublicClubController;
use App\Http\Controllers\Api\PublicPlayerController;
use App\Http\Controllers\Api\StateController;
use Illuminate\Support\Facades\Route;

// CR-11 — public, logged-out-visible content. No auth; see PublicClubResource
// for exactly what's exposed (nothing private: no CAC, phones, emails, dues).
Route::prefix('public')->group(function () {
    Route::get('clubs', [PublicClubController::class, 'index']);
    Route::get('clubs/{club}', [PublicClubController::class, 'show']);

    // Static reference list for state dropdowns (registration, admin forms).
    Route::get('states', [StateController::class, 'index']);

    // Public player directory — approved/active players only.
    Route::get('players', [PublicPlayerController::class, 'index']);
    Route::get('players/{playerCode}', [PublicPlayerController::class, 'show']);
});
