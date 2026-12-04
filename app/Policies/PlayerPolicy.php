<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Player;
use App\Models\User;

/**
 * Stub until M4 (players) lands: Super Admin / Secretary can read players,
 * a player can read their own profile, nobody else.
 */
class PlayerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    public function view(User $user, Player $player): bool
    {
        return ($player->user_id !== null && $player->user_id === $user->id) || $this->viewAny($user);
    }

    public function update(User $user, Player $player): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }
}
