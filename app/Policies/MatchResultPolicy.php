<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Recording/correcting ranking-point results — Technical and Content Manager,
 * with Super Admin as the usual override. Tournament results never write here
 * automatically; Content Manager may add those points manually.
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
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Technical->value, Role::ContentManager->value]);
    }
}
