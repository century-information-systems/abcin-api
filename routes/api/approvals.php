<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ApprovalController;
use Illuminate\Support\Facades\Route;

// M5 — Approvals. A club's own add/edit/remove stays under /clubs; this is
// only the decision (approve/reject), gated by App\Policies\MembershipPolicy
// and PlayerPolicy::approve.
Route::middleware('auth:sanctum')->prefix('approvals')->group(function () {
    Route::get('/', [ApprovalController::class, 'index']);
    Route::post('memberships/{membership}/approve', [ApprovalController::class, 'approveMembership']);
    Route::post('memberships/{membership}/reject', [ApprovalController::class, 'rejectMembership']);
    Route::post('players/{player}/approve', [ApprovalController::class, 'approvePlayer']);
});
