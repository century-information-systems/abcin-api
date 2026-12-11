<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListApprovalsRequest;
use App\Http\Requests\RejectMembershipRequest;
use App\Http\Resources\MemberResource;
use App\Http\Resources\PlayerResource;
use App\Models\Membership;
use App\Models\Player;
use App\Services\ApprovalService;
use App\Services\PlayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Approvals. Two different queues, two different policies: pending
 * memberships (a club added someone, or a player asked to join — decided
 * by the owning club, or Super Admin) and pending players (self-registered,
 * not yet ABCIN-verified — decided by Super Admin/Secretary/Technical).
 * `kind` picks which (defaults to membership) — see ApprovalService for
 * why they aren't merged into one paginator.
 */
class ApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalService $approvalService,
        private readonly PlayerService $playerService,
    ) {}

    /** GET /approvals?kind=membership|player */
    public function index(ListApprovalsRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (($data['kind'] ?? 'membership') === 'player') {
            Gate::authorize('viewAny', Player::class);

            $players = $this->approvalService->playerQueue($data, $request->user());

            return $this->paginated($players, PlayerResource::collection($players->items()));
        }

        Gate::authorize('viewAny', Membership::class);

        $memberships = $this->approvalService->membershipQueue($data, $request->user());

        return $this->paginated($memberships, MemberResource::collection($memberships->items()));
    }

    /** POST /approvals/memberships/{membership}/approve */
    public function approveMembership(Membership $membership): JsonResponse
    {
        Gate::authorize('decide', $membership);

        return $this->ok(new MemberResource($this->approvalService->approveMembership($membership)), 'Membership approved.');
    }

    /** POST /approvals/memberships/{membership}/reject */
    public function rejectMembership(RejectMembershipRequest $request, Membership $membership): JsonResponse
    {
        Gate::authorize('decide', $membership);

        return $this->ok(
            new MemberResource($this->approvalService->rejectMembership($membership, $request->string('reason')->value())),
            'Membership rejected.',
        );
    }

    /** POST /approvals/players/{player}/verify — shared with PlayerController::verify(). */
    public function verifyPlayer(Player $player, Request $request): JsonResponse
    {
        Gate::authorize('verify', $player);

        try {
            return $this->ok(new PlayerResource($this->playerService->verify($player, $request->user())), 'Player verified.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }
    }
}
