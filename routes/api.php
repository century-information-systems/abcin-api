<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Versioned under /api/v1, then split one file per module under routes/api/
| — require each module's file here as it lands, in Technical Build Plan
| order. Every authenticated route group below carries 'auth:sanctum'; add
| ->middleware('role:<role>') (Spatie) on top per-route where a module
| needs to restrict to specific roles (see §2 of the Requirements doc).
*/

Route::prefix('v1')->group(function () {
    require __DIR__.'/api/health.php';

    require __DIR__.'/api/auth.php';
    require __DIR__.'/api/public.php'; // CR-11 — public clubs directory
    require __DIR__.'/api/clubs.php'; // M3
    require __DIR__.'/api/players.php'; // M4
    require __DIR__.'/api/approvals.php'; // M5
    require __DIR__.'/api/coordinators.php'; // M6
    require __DIR__.'/api/payments.php'; // M7
    require __DIR__.'/api/news.php'; // M8
    require __DIR__.'/api/leaders.php'; // CR-13 — ABCIN leadership page
    require __DIR__.'/api/gallery.php'; // photo gallery (Content Manager uploads)
    require __DIR__.'/api/advertisements.php'; // paid adverts (Content Manager uploads)
    require __DIR__.'/api/rankings.php'; // M9
    require __DIR__.'/api/tournaments.php'; // M10
    require __DIR__.'/api/admin.php'; // transfer windows, brought forward from M11
    require __DIR__.'/api/users.php'; // User Management
    // M12 — require __DIR__.'/api/notifications.php';
});
