<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

// M7 — Payments. A payer (Club/Player) creates/initializes their own
// payment; Super Admin/Financial Secretary view the ledger and confirm
// bank transfers. Access rules live in App\Policies\PaymentPolicy.
Route::post('payments/paystack/webhook', [PaymentController::class, 'webhook']); // public, signature-verified

Route::middleware('auth:sanctum')->prefix('payments')->group(function () {
    Route::get('/', [PaymentController::class, 'index']);
    Route::get('summary', [PaymentController::class, 'summary']);
    Route::get('{payment}', [PaymentController::class, 'show']);
    Route::post('/', [PaymentController::class, 'store']);
    Route::post('paystack/initialize', [PaymentController::class, 'initializePaystack']);
    Route::patch('{payment}/confirm', [PaymentController::class, 'confirm']);
});
