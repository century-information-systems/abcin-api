<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportPlayersRequest;
use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Club;
use App\Models\Membership;
use App\Services\ClubService;
use App\Services\PlayerImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * M3 — a club's member roster. {membership} is a membership id, scoped to the
 * club in the URL (a membership of another club 404s).
 */
class ClubMemberController extends Controller
{
    public function __construct(
        private readonly ClubService $clubService,
        private readonly PlayerImportService $playerImport,
    ) {}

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
        Gate::authorize('addMembers', $club);

        try {
            return $this->created(new MemberResource($this->clubService->addMember($club, $request->validated())), 'Member added.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * POST /clubs/{club}/members/import — a club bulk-uploading its own
     * roster. The sheet's own club columns are ignored; every row is
     * attached to this club as a primary member. Gated the same as a
     * single add (`addMembers`) — a club can't add members until its
     * registration fee is paid, import or not.
     */
    public function import(ImportPlayersRequest $request, Club $club): JsonResponse
    {
        Gate::authorize('addMembers', $club);

        $report = $this->playerImport->importFromFile($request->file('file')->getRealPath(), $club);

        return $this->ok($report, 'Import complete.');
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
