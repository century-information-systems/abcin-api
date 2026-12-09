<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicClubResource;
use App\Services\ClubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CR-11 — the public, logged-out-visible clubs directory. Active clubs
 * only; see PublicClubResource for exactly what's exposed.
 */
class PublicClubController extends Controller
{
    public function __construct(private readonly ClubService $clubService) {}

    /** GET /public/clubs?search=&state=&page= */
    public function index(Request $request): JsonResponse
    {
        $clubs = $this->clubService->publicList([
            'search' => $request->query('search'),
            'state' => $request->query('state'),
            'per_page' => $request->integer('per_page', 20),
        ]);

        return $this->paginated($clubs, PublicClubResource::collection($clubs->items()));
    }

    /** GET /public/clubs/{club} */
    public function show(int $club): JsonResponse
    {
        return $this->ok(new PublicClubResource($this->clubService->publicShow($club)));
    }
}
