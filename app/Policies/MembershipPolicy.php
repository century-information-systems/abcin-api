<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;

/**
 * A club creates and removes its own memberships (ClubPolicy::manageMembers)
 * but never decides one — approving or rejecting is ABCIN's call only, the
 * single most important rule in M5. No `isOwnedBy` check here on purpose:
 * owning the membership is irrelevant to deciding it.
 */
class MembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    public function decide(User $user, Membership $membership): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }
}
