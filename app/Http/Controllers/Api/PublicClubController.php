<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicClubResource;
use App\Http\Resources\UnclaimedClubResource;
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

    /**
     * GET /public/clubs/unclaimed?search= — the registration form's
     * pick-list of clubs ABCIN already knows about (paper-registry import)
     * that nobody has claimed with a login yet.
     */
    public function unclaimed(Request $request): JsonResponse
    {
        return $this->ok(UnclaimedClubResource::collection($this->clubService->unclaimed($request->query('search'))));
    }
}
