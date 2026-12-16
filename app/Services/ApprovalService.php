<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Mail\MembershipApprovedMail;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The decision, not the record. Clubs create pending memberships
 * (ClubService::addMember) and players request them (PlayerService::
 * requestMembership); this service is the only thing that moves either out
 * of pending. Player-record verification itself (status + player_code)
 * stays in PlayerService::verify() — ApprovalController::verifyPlayer()
 * just calls it, so there is exactly one implementation either path can
 * reach.
 */
class ApprovalService
{
    /**
     * The pending membership queue. Kept separate from the player queue
     * (ApprovalController splits them by `kind`) rather than merged into one
     * paginator — the two underlying models don't share a shape, and a
     * reviewer works one list or the other, not an interleaved feed.
     *
     * A club only ever sees its own queue — membership decisions moved to
     * MembershipPolicy::decide = the owning club (Super Admin keeps a
     * cross-club override), so the queue itself is scoped the same way,
     * never trusting a club-supplied club_id filter over its own club. A
     * Coordinator gets the same treatment, scoped to its zone's clubs
     * rather than one club.
     *
     * @param  array{club_id?: int|null, per_page?: int|null}  $filters
     */
    public function membershipQueue(array $filters, User $user): LengthAwarePaginator
    {
        return Membership::query()
            ->where('status', MembershipStatus::Pending)
            ->when(
                $user->hasRole(Role::Club->value),
                fn ($query) => $query->where('club_id', $user->club?->id),
                fn ($query) => $query
                    ->when(
                        $user->hasRole(Role::Coordinator->value),
                        fn ($q) => $q->whereHas('club', fn ($c) => $c->whereIn('state', $user->coordinator?->zoneStates() ?? [])),
                    )
                    ->when($filters['club_id'] ?? null, fn ($q, int $clubId) => $q->where('club_id', $clubId)),
            )
            ->with(['player', 'club'])
            ->oldest('id') // oldest-waiting first — a queue is worked from the back
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array{per_page?: int|null}  $filters
     */
    public function playerQueue(array $filters, User $user): LengthAwarePaginator
    {
        return Player::query()
            ->where('status', 'pending')
            ->when(
                $user->hasRole(Role::Coordinator->value),
                fn ($query) => $query->whereHas(
                    'memberships.club',
                    fn ($c) => $c->whereIn('state', $user->coordinator?->zoneStates() ?? []),
                ),
            )
            ->oldest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function approveMembership(Membership $membership): Membership
    {
        if ($membership->status !== MembershipStatus::Pending) {
            throw new \InvalidArgumentException('This request has already been decided.');
        }

        $approved = DB::transaction(function () use ($membership) {
            $membership->update([
                'status' => MembershipStatus::Approved,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            Log::info("Membership approved: {$membership->id}");

            return $membership->fresh(['player', 'club']);
        });

        // Outside the transaction, failures swallowed: an approved membership
        // stays approved even if the mail can't be queued. A club-added member
        // often has no email at all, which is not an error.
        if ($email = $approved->player?->email) {
            try {
                Mail::to($email)->queue(new MembershipApprovedMail($approved));
            } catch (\Throwable $e) {
                Log::warning("Membership approval email not queued for membership {$approved->id}: {$e->getMessage()}");
            }
        }

        return $approved;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function rejectMembership(Membership $membership, string $reason): Membership
    {
        if ($membership->status !== MembershipStatus::Pending) {
            throw new \InvalidArgumentException('This request has already been decided.');
        }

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
