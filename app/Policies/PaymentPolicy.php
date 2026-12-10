<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

/**
 * A payer (Club or Player) only ever creates, views and verifies their own
 * payments, and — for a Club — lists/summarizes only its own ledger (the
 * controller forces club_id to the caller's own club regardless of what's
 * asked for). Super Admin/Financial Secretary see the whole ledger and can
 * also trigger a verify (e.g. chasing up a stuck payment on a club's
 * behalf) — there is nothing left for them to "decide" the way a bank
 * transfer confirmation used to be; Paystack is the only method now.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::FinancialSecretary->value, Role::Club->value]);
    }

    /** A specific payment: admin roles see any; a Club only its own (viewAny does not imply this — a Club's "any" is scoped server-side, not "every payment in the system"). */
    public function view(User $user, Payment $payment): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::FinancialSecretary->value]) || $payment->isOwnedBy($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([Role::Club->value, Role::Player->value]);
    }

    public function verify(User $user, Payment $payment): bool
    {
        return $this->view($user, $payment);
    }
}
