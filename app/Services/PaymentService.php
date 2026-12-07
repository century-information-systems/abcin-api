<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\PaymentReceiptMail;
use App\Models\Club;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(private readonly PaystackClient $paystack) {}

    public function initializePaystack(Model $payable, Club $club, PaymentType $type, string $email, string $callbackUrl): array
    {
        if ($type === PaymentType::PlayerDues) {
            $this->assertPlayerDuesAllowed($payable, $club);
        }

        $reference = 'ABCIN-'.Str::upper(Str::random(10));
        $amount = $this->amountKobo($type, $club);

        $payment = DB::transaction(fn () => $payable->payments()->create([
            'club_id' => $club->id,
            'type' => $type->value,
            'amount' => $amount,
            'method' => PaymentMethod::Paystack->value,
            'status' => PaymentStatus::Pending->value,
            'paystack_reference' => $reference,
        ]));

        $data = $this->paystack->initializeTransaction($email, $amount, $reference, $callbackUrl);

        Log::info("Paystack payment initialized: {$payment->id} ({$reference})");

        return ['payment' => $payment, 'authorization_url' => $data['authorization_url']];
    }

    public function createBankTransfer(Model $payable, Club $club, PaymentType $type): Payment
    {
        if ($type === PaymentType::PlayerDues) {
            $this->assertPlayerDuesAllowed($payable, $club);
        }

        $payment = DB::transaction(fn () => $payable->payments()->create([
            'club_id' => $club->id,
            'type' => $type->value,
            'amount' => $this->amountKobo($type, $club),
            'method' => PaymentMethod::BankTransfer->value,
            'status' => PaymentStatus::Pending->value,
        ]));

        Log::info("Bank transfer payment created: {$payment->id}");

        return $payment;
    }

    /**
     * Never trusts the webhook body alone — re-verifies against Paystack
     * before completing. Idempotent: a second webhook for an
     * already-completed payment, or an unknown reference, is a no-op.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handlePaystackWebhook(array $payload): void
    {
        $reference = $payload['data']['reference'] ?? null;

        if (! $reference || ($payload['event'] ?? null) !== 'charge.success') {
            return;
        }

        $payment = Payment::where('paystack_reference', $reference)->first();

        if (! $payment || $payment->status === PaymentStatus::Completed) {
            return;
        }

        $verified = $this->paystack->verifyTransaction($reference);

        if (($verified['status'] ?? null) !== 'success' || (int) ($verified['amount'] ?? -1) !== $payment->amount) {
            $payment->update(['status' => PaymentStatus::Failed->value]);
            Log::info("Paystack payment failed verification: {$payment->id}");

            return;
        }

        $payment->update(['status' => PaymentStatus::Completed->value]);
        $this->sendReceipt($payment);

        Log::info("Paystack payment completed: {$payment->id}");
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function confirmBankTransfer(Payment $payment, User $admin): Payment
    {
        if ($payment->method !== PaymentMethod::BankTransfer || $payment->status !== PaymentStatus::Pending) {
            throw new \InvalidArgumentException('Only a pending bank transfer can be confirmed.');
        }

        $payment->update([
            'status' => PaymentStatus::Completed->value,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
        ]);

        $this->sendReceipt($payment);

        Log::info("Bank transfer confirmed: {$payment->id} by {$admin->id}");

        return $payment->refresh();
    }

    /**
     * @return array{total_revenue: int, pending_payments: int, this_month: int}
     */
    public function summary(): array
    {
        return [
            'total_revenue' => (int) Payment::where('status', PaymentStatus::Completed->value)->sum('amount'),
            'pending_payments' => Payment::where('status', PaymentStatus::Pending->value)->count(),
            'this_month' => (int) Payment::where('status', PaymentStatus::Completed->value)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('amount'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function ledger(array $filters): LengthAwarePaginator
    {
        return Payment::query()
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['club_id'] ?? null, fn ($q, $v) => $q->where('club_id', $v))
            ->latest()
            ->paginate($filters['per_page'] ?? 15);
    }

    /** When a club last renewed (or registered, if never renewed), plus a year. No enforcement — display only. */
    public function renewalDueDate(Club $club): ?CarbonImmutable
    {
        $lastRenewal = $club->payments()
            ->where('type', PaymentType::ClubRenewal->value)
            ->where('status', PaymentStatus::Completed->value)
            ->latest('confirmed_at')
            ->first();

        $anchor = $lastRenewal?->confirmed_at ?? $club->registration_date;

        return $anchor ? CarbonImmutable::parse($anchor)->addYear() : null;
    }

    public function hasPaidRegistration(Club $club): bool
    {
        return $club->payments()
            ->where('type', PaymentType::ClubRegistration->value)
            ->where('status', PaymentStatus::Completed->value)
            ->exists();
    }

    private function amountKobo(PaymentType $type, Club $club): int
    {
        return match ($type) {
            PaymentType::ClubRegistration => (int) config('payments.club_registration_kobo'),
            PaymentType::ClubRenewal => (int) config('payments.club_renewal_kobo'),
            PaymentType::PlayerDues => (int) ($club->monthly_dues_kobo ?: 0),
            PaymentType::EventFee => throw new \InvalidArgumentException('Event fees are not available yet.'),
        };
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function assertPlayerDuesAllowed(Player $player, Club $club): void
    {
        $membership = $player->memberships()
            ->where('club_id', $club->id)
            ->where('status', MembershipStatus::Approved->value)
            ->exists();

        if (! $membership) {
            throw new \InvalidArgumentException('You are not an approved member of this club.');
        }

        if (($club->monthly_dues_kobo ?: 0) <= 0) {
            throw new \InvalidArgumentException('This club has not set a monthly due — nothing to pay.');
        }
    }

    private function sendReceipt(Payment $payment): void
    {
        $email = $payment->payable?->user?->email;

        if ($email) {
            Mail::to($email)->queue(new PaymentReceiptMail($payment));
        }
    }
}
