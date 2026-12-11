<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Content Manager owns the gallery, Super Admin can manage it too.
 * Everyone else only ever sees published photos via GET /gallery
 * (no policy check — that endpoint is public).
 */
class GalleryImagePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::ContentManager->value]);
    }
}
