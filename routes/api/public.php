<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PublicClubController;
use Illuminate\Support\Facades\Route;

// CR-11 — public, logged-out-visible content. No auth; see PublicClubResource
// for exactly what's exposed (nothing private: no CAC, phones, emails, dues).
Route::prefix('public')->group(function () {
    Route::get('clubs', [PublicClubController::class, 'index']);
    Route::get('clubs/{club}', [PublicClubController::class, 'show']);
});
