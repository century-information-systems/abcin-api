<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Recording/correcting match results — Technical's own scope (see
 * Role::Technical's docblock), with Super Admin as the usual override.
 * The rankings computed from these results are public; this policy only
 * guards the write side.
 */
class MatchResultPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Technical->value]);
    }
}
