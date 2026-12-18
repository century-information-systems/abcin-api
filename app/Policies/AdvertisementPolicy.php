<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Content Manager and Super Admin manage adverts (same rule as the
 * gallery). Everyone else only ever sees live adverts through the public
 * GET /advertisements endpoint, which has no policy check.
 */
class AdvertisementPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::ContentManager->value]);
    }
}
