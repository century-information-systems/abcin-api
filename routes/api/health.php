<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Unauthenticated — the frontend dev's first thing to hit when standing up
// a module against the real backend instead of a mock.
Route::get('/health', fn () => response()->json([
    'data' => ['status' => 'ok'],
    'message' => 'OK',
]));
