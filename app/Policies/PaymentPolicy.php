<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

/**
 * A payer (Club or Player) only ever creates, views and verifies their own
 * payments. Super Admin/Financial Secretary see the whole ledger and can
 * also trigger a verify (e.g. chasing up a stuck payment on a club's
 * behalf) — there is nothing left for them to "decide" the way a bank
 * transfer confirmation used to be; Paystack is the only method now.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([Role::SuperAdmin->value, Role::FinancialSecretary->value]);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $this->viewAny($user) || $payment->isOwnedBy($user);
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
