<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

// Payments. A payer (Club/Player) creates/initializes their own payment via
// Paystack (the only method); the same payer or Super Admin/Financial
// Secretary can verify it. Access rules live in App\Policies\PaymentPolicy.
Route::post('payments/paystack/webhook', [PaymentController::class, 'webhook']); // public, signature-verified

Route::middleware('auth:sanctum')->prefix('payments')->group(function () {
    Route::get('/', [PaymentController::class, 'index']);
    Route::get('summary', [PaymentController::class, 'summary']);
    Route::get('fees', [PaymentController::class, 'fees']);
    Route::get('export', [PaymentController::class, 'export']);
    Route::get('{payment}', [PaymentController::class, 'show']);
    Route::post('paystack/initialize', [PaymentController::class, 'initializePaystack']);
    Route::post('{payment}/verify', [PaymentController::class, 'verify']);
    Route::get('{payment}/certificate/base64', [PaymentController::class, 'certificate']);
    Route::get('{payment}/certificate', [PaymentController::class, 'certificateFile']);
});
