<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Account management (role, status, forced password reset) is as sensitive
 * as editing another person's login credentials — Super Admin only, same
 * bar PlayerPolicy::manageAccount already sets. A Super Admin can never
 * change their own role or suspend themselves — the one way to end up with
 * zero working admin accounts.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    public function updateRole(User $user, User $target): bool
    {
        return $user->hasRole(Role::SuperAdmin->value) && $user->id !== $target->id;
    }

    public function changeStatus(User $user, User $target): bool
    {
        return $user->hasRole(Role::SuperAdmin->value) && $user->id !== $target->id;
    }

    public function forcePasswordReset(User $user, User $target): bool
    {
        return $user->hasRole(Role::SuperAdmin->value) && $user->id !== $target->id;
    }
}
