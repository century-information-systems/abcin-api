<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * CR-13 — same shape as NewsArticlePolicy: Content Manager has full CRUD
 * over the leadership page, Super Admin can manage it too; everyone else
 * only ever sees published leaders, via the public GET /leaders endpoint
 * (no policy check — that one's public).
 */
class LeaderPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::ContentManager->value]);
    }
}
