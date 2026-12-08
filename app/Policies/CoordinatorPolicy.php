<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * ABCIN's own zonal/state coordinator directory — Super Admin only, both
 * to manage it and to message a coordinator from it.
 */
class CoordinatorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    public function manage(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }
}
