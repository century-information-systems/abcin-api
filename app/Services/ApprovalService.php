<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\Player;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M5 — the decision, not the record. Clubs create pending memberships
 * (ClubService::addMember) and players request them (PlayerService::
 * requestMembership); this service is the only thing that moves either out
 * of pending. Player-record approval itself (status + player_code) stays in
 * PlayerService::approve() — ApprovalController::approvePlayer() just calls
 * it, so there is exactly one implementation either path can reach.
 */
class ApprovalService
{
    /**
     * The pending membership queue. Kept separate from the player queue
     * (ApprovalController splits them by `kind`) rather than merged into one
     * paginator — the two underlying models don't share a shape, and a
     * reviewer works one list or the other, not an interleaved feed.
     *
     * @param  array{club_id?: int|null, per_page?: int|null}  $filters
     */
    public function membershipQueue(array $filters): LengthAwarePaginator
    {
        return Membership::query()
            ->where('status', MembershipStatus::Pending)
            ->when($filters['club_id'] ?? null, fn ($query, int $clubId) => $query->where('club_id', $clubId))
            ->with(['player', 'club'])
            ->oldest('id') // oldest-waiting first — a queue is worked from the back
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array{per_page?: int|null}  $filters
     */
    public function playerQueue(array $filters): LengthAwarePaginator
    {
        return Player::query()
            ->where('status', 'pending')
            ->oldest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function approveMembership(Membership $membership): Membership
    {
        return DB::transaction(function () use ($membership) {
            $membership->update([
                'status' => MembershipStatus::Approved,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            Log::info("Membership approved: {$membership->id}");

            return $membership->fresh(['player', 'club']);
        });
    }

    public function rejectMembership(Membership $membership, string $reason): Membership
    {
        return DB::transaction(function () use ($membership, $reason) {
            $membership->update([
                'status' => MembershipStatus::Rejected,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ]);

            Log::info("Membership rejected: {$membership->id}");

            return $membership->fresh(['player', 'club']);
        });
    }
}
