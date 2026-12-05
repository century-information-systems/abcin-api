<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Player;
use App\Models\User;

/**
 * A player can read/update only their own record. Super Admin and Secretary
 * can read every player and approve one; only Super Admin can suspend,
 * mirroring ClubPolicy's split between the two admin roles.
 */
class PlayerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    public function view(User $user, Player $player): bool
    {
        return $this->isOwnedBy($user, $player) || $this->viewAny($user);
    }

    public function update(User $user, Player $player): bool
    {
        return $this->isOwnedBy($user, $player) || $user->hasRole(Role::SuperAdmin->value);
    }

    /** Flips status to active and mints the player code. */
    public function approve(User $user, Player $player): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    public function changeStatus(User $user, Player $player): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    private function isOwnedBy(User $user, Player $player): bool
    {
        return $player->user_id !== null && $player->user_id === $user->id;
    }
}
