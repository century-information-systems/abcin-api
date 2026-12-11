<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Services\PaymentService;

/**
 * A club creates and removes its own memberships (ClubPolicy::manageMembers)
 * and now also decides them — a club approving/rejecting someone joining
 * IT is a different decision from ABCIN verifying who that person actually
 * is (PlayerPolicy::verify). Super Admin keeps a cross-club override on
 * both viewing and deciding, for when ABCIN needs to step in. A Coordinator
 * gets the same override, but only within its own zone — the queue itself
 * is scoped the same way in ApprovalService::membershipQueue().
 */
class MembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            Role::SuperAdmin->value,
            Role::Secretary->value,
            Role::Club->value,
            Role::Coordinator->value,
        ]);
    }

    /** CR-8 — an overdue club can still see its queue, but can't decide anything in it until it's in good standing. */
    public function decide(User $user, Membership $membership): bool
    {
        if ($user->hasRole(Role::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasRole(Role::Coordinator->value)) {
            return ($user->coordinator?->coversState($membership->club->state) ?? false)
                && app(PaymentService::class)->isInGoodStanding($membership->club);
        }

        return $membership->club->isOwnedBy($user)
            && app(PaymentService::class)->isInGoodStanding($membership->club);
    }
}
