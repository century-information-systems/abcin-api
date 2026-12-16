<?php

declare(strict_types=1);

use App\Http\Controllers\Api\BracketController;
use App\Http\Controllers\Api\TournamentController;
use App\Http\Controllers\Api\TournamentGameResultController;
use App\Http\Controllers\Api\TournamentPaymentController;
use App\Http\Controllers\Api\TournamentWinnerController;
use Illuminate\Support\Facades\Route;

Route::get('tournament-events/catalog', [TournamentController::class, 'catalog']);
Route::get('tournaments', [TournamentController::class, 'index']);
Route::get('tournaments/{identifier}', [TournamentController::class, 'show']);
Route::post('tournament-payments/webhook', [TournamentPaymentController::class, 'webhook']);
Route::get('tournament-events/{event}/bracket', [BracketController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('admin/tournaments', [TournamentController::class, 'manageIndex']);
    Route::post('admin/tournaments', [TournamentController::class, 'store']);
    Route::get('admin/tournaments/{tournament}', [TournamentController::class, 'manageShow']);
    Route::patch('admin/tournaments/{tournament}', [TournamentController::class, 'update']);
    Route::post('admin/tournaments/{tournament}/publish', [TournamentController::class, 'publish']);
    Route::post('admin/tournaments/{tournament}/close-registration', [TournamentController::class, 'closeRegistration']);
    Route::post('admin/tournaments/{tournament}/complete', [TournamentController::class, 'complete']);
    Route::get('admin/tournaments/{tournament}/audit', [TournamentController::class, 'audit']);
    Route::post('admin/tournaments/{tournament}/assets', [TournamentController::class, 'upload']);
    Route::get('admin/tournaments/{tournament}/entries', [TournamentController::class, 'entries']);
    Route::get('admin/tournaments/{tournament}/winners', [TournamentWinnerController::class, 'index']);
    Route::post('admin/tournaments/{tournament}/winners', [TournamentWinnerController::class, 'store']);
    Route::patch('admin/tournament-winners/{winner}', [TournamentWinnerController::class, 'update']);
    Route::delete('admin/tournament-winners/{winner}', [TournamentWinnerController::class, 'destroy']);
    Route::patch('admin/event-entries/{entry}/review', [TournamentController::class, 'review']);
    Route::post('tournament-events/{event}/enter', [TournamentController::class, 'enter']);
    Route::get('my-tournament-entries', [TournamentController::class, 'myEntries']);
    Route::get('tournament-players', [TournamentController::class, 'players']);
    Route::post('event-entries/{entry}/accept', [TournamentController::class, 'accept']);
    Route::post('event-entries/{entry}/withdraw', [TournamentController::class, 'withdraw']);
    Route::post('event-entries/{entry}/pay', [TournamentPaymentController::class, 'initialize']);
    Route::post('tournament-payments/{payment}/verify', [TournamentPaymentController::class, 'verify']);
    Route::get('admin/tournament-events/{event}/bracket', [BracketController::class, 'manageShow']);
    Route::post('admin/tournament-events/{event}/bracket', [BracketController::class, 'generate']);
    Route::post('admin/brackets/{bracket}/publish', [BracketController::class, 'publish']);
    Route::post('admin/brackets/{bracket}/seed-knockout', [BracketController::class, 'seedKnockout']);
    Route::post('admin/brackets/{bracket}/reseed', [BracketController::class, 'reseed']);
    Route::patch('admin/bracket-matches/{match}/result', [BracketController::class, 'result']);
    Route::patch('admin/bracket-matches/{match}/correction', [BracketController::class, 'correct']);
    Route::get('admin/bracket-matches/{match}/correction-impact', [BracketController::class, 'correctionImpact']);
    Route::get('admin/game-results', [TournamentGameResultController::class, 'index']);
    Route::post('admin/game-results', [TournamentGameResultController::class, 'store']);
});
