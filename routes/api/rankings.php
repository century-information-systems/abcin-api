<?php

declare(strict_types=1);

use App\Http\Controllers\Api\MatchResultController;
use App\Http\Controllers\Api\RankingController;
use Illuminate\Support\Facades\Route;

// M9 — Rankings, computed live from match_results. The leaderboard is
// public (same convention as news/gallery); recording/correcting a match
// result is gated by App\Policies\MatchResultPolicy (Technical/Super Admin).
Route::get('rankings', [RankingController::class, 'index']);

Route::middleware('auth:sanctum')->prefix('match-results')->group(function () {
    Route::get('/', [MatchResultController::class, 'index']);
    Route::post('/', [MatchResultController::class, 'store']);
    Route::patch('{matchResult}', [MatchResultController::class, 'update']);
    Route::delete('{matchResult}', [MatchResultController::class, 'destroy']);
});
