<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Account-level management (role, status, forced password reset) for the
 * User Management screen — distinct from editing a Club/Player's own
 * profile fields, which stay in ClubService/PlayerService. Suspending or
 * reactivating here mirrors the exact pattern ClubService::suspend() and
 * PlayerService::suspend() already use on the linked account, generalized
 * since this acts on the User directly rather than through a Club/Player.
 */
class UserService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return User::query()
            ->with(['club', 'player', 'coordinator'])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->role($role))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function updateRole(User $user, Role $role): User
    {
        return DB::transaction(function () use ($user, $role) {
            $oldRole = $user->getRoleNames()->first();
            $user->syncRoles([$role->value]);
            if ($oldRole !== $role->value) {
                app(AuditTrail::class)->record('user.role_changed', 'user', $user->id, $user->name.' role changed', ['old' => $oldRole, 'new' => $role->value]);
            }

            Log::info("User {$user->id} role set to {$role->value}");

            return $user->fresh();
        });
    }

    /** Suspending a login also revokes its existing tokens, same as suspending a Club/Player. */
    public function suspend(User $user): User
    {
        $user->forceFill(['status' => 'suspended'])->save();
        $user->tokens()->delete();

        Log::info("User suspended: {$user->id}");

        return $user->fresh();
    }

    public function reactivate(User $user): User
    {
        $user->forceFill(['status' => 'active'])->save();

        Log::info("User reactivated: {$user->id}");

        return $user->fresh();
    }

    public function forcePasswordReset(User $user): User
    {
        $user->forceFill(['must_change_password' => true])->save();

        Log::info("User {$user->id} flagged for a forced password change");

        return $user->fresh();
    }
}
