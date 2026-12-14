<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\ClubMemberController;
use App\Http\Controllers\Api\ClubOfficialController;
use Illuminate\Support\Facades\Route;

// M3 — Clubs. Registration is POST /auth/register with type=club.
// Access rules live in App\Policies\ClubPolicy.
Route::middleware('auth:sanctum')->prefix('clubs')->group(function () {
    Route::get('/', [ClubController::class, 'index']);
    Route::get('summary', [ClubController::class, 'summary']);
    Route::get('export', [ClubController::class, 'export']);
    Route::post('import', [ClubController::class, 'import']);
    Route::get('{club}', [ClubController::class, 'show']);
    Route::patch('{club}', [ClubController::class, 'update']);
    Route::delete('{club}', [ClubController::class, 'destroy']);
    Route::patch('{club}/state', [ClubController::class, 'updateState']);
    Route::post('{club}/approve', [ClubController::class, 'approve']);
    Route::post('{club}/suspend', [ClubController::class, 'suspend']);
    Route::post('{club}/register-existing', [ClubController::class, 'registerExisting']);
    Route::get('{club}/stats', [ClubController::class, 'stats']);
    Route::get('{club}/report', [ClubController::class, 'report']);

    // Private documents, returned as base64 data URLs after a policy check.
    Route::get('{club}/media/{slot}/base64', [ClubController::class, 'mediaAsDataUrl'])
        ->whereIn('slot', ['cac']);

    Route::scopeBindings()->group(function () {
        Route::get('{club}/officials/{official}/media/id-document/base64', [ClubController::class, 'officialIdDocument']);

        // CR-12 — excos beyond the chairman captured at registration.
        Route::get('{club}/officials', [ClubOfficialController::class, 'index']);
        Route::post('{club}/officials', [ClubOfficialController::class, 'store']);
        Route::patch('{club}/officials/{official}', [ClubOfficialController::class, 'update']);
        Route::delete('{club}/officials/{official}', [ClubOfficialController::class, 'destroy']);

        Route::get('{club}/members', [ClubMemberController::class, 'index']);
        Route::post('{club}/members', [ClubMemberController::class, 'store']);
        Route::post('{club}/members/import', [ClubMemberController::class, 'import']);
        Route::patch('{club}/members/{membership}', [ClubMemberController::class, 'update']);
        Route::delete('{club}/members/{membership}', [ClubMemberController::class, 'destroy']);
    });
});
