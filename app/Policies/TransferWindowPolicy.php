<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Super Admin only — opening/closing a transfer window affects every club
 * and player in the system.
 */
class TransferWindowPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // any authenticated user can see whether a window is open
    }

    public function manage(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }
}
