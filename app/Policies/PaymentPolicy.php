<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

/**
 * A payer (Club or Player) only ever creates and views their own payments.
 * Deciding a pending bank transfer — like deciding a membership in M5 — is
 * ABCIN's call only: Super Admin or Financial Secretary, never the payer.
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

    public function confirm(User $user, Payment $payment): bool
    {
        return $this->viewAny($user);
    }
}
