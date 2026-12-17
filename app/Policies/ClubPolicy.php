<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use App\Services\PaymentService;

/**
 * A Club account can only read/write its own club (and its members); Super
 * Admin and Secretary can read every club; only Super Admin can change a
 * club's status or edit a club that isn't theirs. Player also gets
 * viewAny — M4's "request to join a club" needs a directory to pick from,
 * and ClubResource's list fields (name, code, address, chairman) carry
 * nothing a club wouldn't already show a prospective member. Financial
 * Secretary gets it too (RBAC audit: it could see the payment ledger but
 * not the club a payment named).
 */
class ClubPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            Role::SuperAdmin->value,
            Role::Secretary->value,
            Role::Player->value,
            Role::FinancialSecretary->value,
            Role::Coordinator->value,
        ]);
    }

    /**
     * A Coordinator's "viewAny" only grants the listing — the listing
     * itself is scoped to the coordinator's own zone in ClubService::list(),
     * so this stays a single-club ability for one outside its zone.
     */
    public function view(User $user, Club $club): bool
    {
        if ($user->hasRole(Role::Coordinator->value)) {
            return $user->coordinator?->coversState($club->state) ?? false;
        }

        return $club->isOwnedBy($user) || $this->viewAny($user);
    }

    /**
     * CR-8 — an overdue club (unpaid registration or lapsed renewal) is
     * read-only: it can view its own data and pay (PaymentPolicy, not
     * this one), but can't touch its profile until it's in good standing
     * again. Super Admin is never subject to this — it can always fix a
     * club's details regardless of that club's payment status.
     */
    public function update(User $user, Club $club): bool
    {
        if ($user->hasRole(Role::SuperAdmin->value)) {
            return true;
        }

        return $club->isOwnedBy($user) && app(PaymentService::class)->isInGoodStanding($club);
    }

    /** Approve / suspend. */
    public function changeStatus(User $user, Club $club): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    /** Delete a club and its login account — Super Admin only. */
    public function delete(User $user, Club $club): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    /** Edit / remove members — same CR-8 good-standing gate as update(). */
    public function manageMembers(User $user, Club $club): bool
    {
        return $this->update($user, $club);
    }

    /** Adding a member — same gate as manageMembers; kept as its own ability for the controller to name. */
    public function addMembers(User $user, Club $club): bool
    {
        return $this->manageMembers($user, $club);
    }

    /**
     * An admin filling in a paper-registry club's details and creating its
     * login on its behalf, in person or by phone — same roles that can see
     * every club, minus Player/Financial Secretary (neither should be
     * creating other clubs' accounts).
     */
    public function registerOnBehalf(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }

    /** Bulk club-list upload — same roles as PlayerPolicy::import. */
    public function import(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::Secretary->value]);
    }
}
