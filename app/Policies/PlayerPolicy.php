<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Player;
use App\Models\User;

/**
 * A player can read/update only their own record. Super Admin, Secretary,
 * Financial Secretary (RBAC audit: it previously had no player ability at
 * all, despite the payment ledger it sees naming players) and Technical can
 * read every player; only Super Admin, Secretary and Technical can verify
 * one's identity, and only Super Admin can suspend.
 */
class PlayerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            Role::SuperAdmin->value,
            Role::Secretary->value,
            Role::FinancialSecretary->value,
            Role::Technical->value,
            Role::Coordinator->value,
        ]);
    }

    /** A Coordinator can only view a player with a membership in its own zone — the listing is scoped the same way in PlayerService::list(). */
    public function view(User $user, Player $player): bool
    {
        if ($user->hasRole(Role::Coordinator->value)) {
            return $this->isOwnedBy($user, $player) || $this->inCoordinatorZone($user, $player);
        }

        return $this->isOwnedBy($user, $player) || $this->viewAny($user);
    }

    public function update(User $user, Player $player): bool
    {
        return $this->isOwnedBy($user, $player) || $user->hasRole(Role::SuperAdmin->value);
    }

    /**
     * Verifies the player's identity (requires a NIN on file), flips
     * status to active and mints the player code. Distinct from a club
     * approving the player's membership (MembershipPolicy::decide) — this
     * is ABCIN/Technical confirming who the person is, not which club
     * they belong to.
     */
    public function verify(User $user, Player $player): bool
    {
        if ($user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value, Role::Technical->value])) {
            return true;
        }

        return $user->hasRole(Role::Coordinator->value) && $this->inCoordinatorZone($user, $player);
    }

    public function changeStatus(User $user, Player $player): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    /** Bulk roster upload naming any club — Super Admin/Secretary only. */
    public function import(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    /**
     * Editing another person's own login credentials (email/phone/
     * password on the User a Player is linked to) is more sensitive than
     * editing their profile fields — Super Admin only, not Secretary.
     */
    public function manageAccount(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    private function isOwnedBy(User $user, Player $player): bool
    {
        return $player->user_id !== null && $player->user_id === $user->id;
    }

    /** True if any of the player's clubs (via its memberships) fall in this coordinator's zone. */
    private function inCoordinatorZone(User $user, Player $player): bool
    {
        $coordinator = $user->coordinator;

        if (! $coordinator) {
            return false;
        }

        return $player->memberships->loadMissing('club')->contains(
            fn ($membership) => $coordinator->coversState($membership->club?->state),
        );
    }
}
