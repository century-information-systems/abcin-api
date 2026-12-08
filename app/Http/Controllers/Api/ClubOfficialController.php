<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClubOfficialRequest;
use App\Http\Requests\UpdateClubOfficialRequest;
use App\Http\Resources\ClubOfficialResource;
use App\Models\Club;
use App\Models\ClubOfficial;
use App\Services\ClubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * CR-12 — a club's excos, beyond the chairman captured at registration.
 * Same CR-8 good-standing gate as the rest of club profile management
 * (ClubPolicy::manageMembers).
 */
class ClubOfficialController extends Controller
{
    public function __construct(private readonly ClubService $clubService) {}

    /** GET /clubs/{club}/officials */
    public function index(Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        return $this->ok(ClubOfficialResource::collection($club->officials()->orderBy('sort_order')->get()));
    }

    /** POST /clubs/{club}/officials */
    public function store(StoreClubOfficialRequest $request, Club $club): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        return $this->created(new ClubOfficialResource($this->clubService->addOfficial($club, $request->validated())), 'Official added.');
    }

    /** PATCH /clubs/{club}/officials/{official} */
    public function update(UpdateClubOfficialRequest $request, Club $club, ClubOfficial $official): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        return $this->ok(new ClubOfficialResource($this->clubService->updateOfficial($official, $request->validated())), 'Official updated.');
    }

    /** DELETE /clubs/{club}/officials/{official} */
    public function destroy(Club $club, ClubOfficial $official): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        $this->clubService->removeOfficial($official);

        return $this->ok(null, 'Official removed.');
    }
}
