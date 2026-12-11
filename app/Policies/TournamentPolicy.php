<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Tournament;
use App\Models\User;

class TournamentPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function view(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function publish(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function reviewEntries(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function generateDraw(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function recordResult(User $user, Tournament $tournament): bool
    {
        return $this->manage($user);
    }

    public function enter(User $user): bool
    {
        return $user->hasRole(Role::Player->value) && $user->player !== null;
    }

    private function manage(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }
}
