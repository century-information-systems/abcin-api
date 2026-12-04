<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Content Manager has full CRUD over news articles; Super Admin can manage
 * them too (oversight); everyone else only ever sees published articles,
 * via the public GET /news endpoints (no policy check — those are public).
 */
class NewsArticlePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::ContentManager->value]);
    }
}
