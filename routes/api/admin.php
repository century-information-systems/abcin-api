<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminChartController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminInsightsController;
use App\Http\Controllers\Api\TransferWindowController;
use Illuminate\Support\Facades\Route;

// Transfer windows — brought forward from M11 as part of the post-M7 batch.
// Access rules live in App\Policies\TransferWindowPolicy.
Route::middleware('auth:sanctum')->group(function () {
    // Static segments before the dashboard's own route so neither shadows the other.
    Route::get('admin/dashboard/chart-options', [AdminChartController::class, 'options']);
    Route::get('admin/dashboard/chart', AdminChartController::class);
    Route::get('admin/dashboard', AdminDashboardController::class);
});
Route::middleware('auth:sanctum')->prefix('admin')->group(function () {
    Route::get('settings', [AdminInsightsController::class, 'settings']);
    Route::patch('settings', [AdminInsightsController::class, 'updateSettings']);
    Route::get('audit-logs', [AdminInsightsController::class, 'auditLogs']);
    Route::get('reports', [AdminInsightsController::class, 'reports']);
    Route::get('reports/exports/{kind}', [AdminInsightsController::class, 'export']);
});
Route::middleware('auth:sanctum')->prefix('transfer-windows')->group(function () {
    Route::get('/', [TransferWindowController::class, 'index']);
    Route::get('current', [TransferWindowController::class, 'current']);
    Route::post('/', [TransferWindowController::class, 'store']);
    Route::delete('{transferWindow}', [TransferWindowController::class, 'destroy']);
});
