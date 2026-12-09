<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\NigerianStates;
use Illuminate\Http\JsonResponse;

/** Backs the state dropdown on club registration/admin forms — see NigerianStates. */
class StateController extends Controller
{
    /** GET /states */
    public function index(): JsonResponse
    {
        return response()->json(['data' => NigerianStates::ALL]);
    }
}
