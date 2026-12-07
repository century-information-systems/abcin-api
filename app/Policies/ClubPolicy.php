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
        ]);
    }

    public function view(User $user, Club $club): bool
    {
        return $club->isOwnedBy($user) || $this->viewAny($user);
    }

    public function update(User $user, Club $club): bool
    {
        return $club->isOwnedBy($user) || $user->hasRole(Role::SuperAdmin->value);
    }

    /** Approve / suspend. */
    public function changeStatus(User $user, Club $club): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    /** Edit / remove members — unaffected by the registration-fee gate below. */
    public function manageMembers(User $user, Club $club): bool
    {
        return $this->update($user, $club);
    }

    /**
     * Adding a member is gated on top of manageMembers: a club can't grow
     * its roster until it has paid its M7 registration fee. Editing or
     * removing an existing member is unaffected — an overdue renewal
     * doesn't freeze the roster the club already has.
     */
    public function addMembers(User $user, Club $club): bool
    {
        return $this->manageMembers($user, $club)
            && app(PaymentService::class)->hasPaidRegistration($club);
    }
}
