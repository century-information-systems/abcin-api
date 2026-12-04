<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Club;
use App\Models\Membership;
use App\Services\ClubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * M3 — a club's member roster. {membership} is a membership id, scoped to the
 * club in the URL (a membership of another club 404s).
 */
class ClubMemberController extends Controller
{
    public function __construct(private readonly ClubService $clubService) {}

    /** GET /clubs/{club}/members */
    public function index(Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        $members = $club->memberships()->with('player')->latest('id')->get();

        return $this->ok(MemberResource::collection($members));
    }

    /** POST /clubs/{club}/members */
    public function store(StoreMemberRequest $request, Club $club): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        try {
            return $this->created(new MemberResource($this->clubService->addMember($club, $request->validated())), 'Member added.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /** PATCH /clubs/{club}/members/{membership} */
    public function update(UpdateMemberRequest $request, Club $club, Membership $membership): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        try {
            return $this->ok(new MemberResource($this->clubService->updateMember($membership, $request->validated())), 'Member updated.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /** DELETE /clubs/{club}/members/{membership} */
    public function destroy(Club $club, Membership $membership): JsonResponse
    {
        Gate::authorize('manageMembers', $club);

        $this->clubService->removeMember($membership);

        return $this->ok(null, 'Member removed.');
    }
}
