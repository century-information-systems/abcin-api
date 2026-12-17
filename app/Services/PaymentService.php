<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DuesCadence;
use App\Enums\MembershipStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\PaymentReceiptMail;
use App\Models\Club;
use App\Models\Payment;
use App\Models\Player;
use App\Services\Paystack\PaystackClient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Paystack is the only payment method (bank transfer was removed — nothing
 * creates one anymore, though PaymentMethod::BankTransfer stays in the
 * enum so any historical row still casts). Double payments are prevented
 * by `slot_key` (see slotKeyFor()): the unique index on
 * (payable_type, payable_id, club_id, type, slot_key) means a club or
 * player can hold at most one pending-or-completed payment per slot —
 * a failed payment frees its slot (slot_key set back to null) for a
 * genuine retry.
 */
class PaymentService
{
    public function __construct(
        private readonly PaystackClient $paystack,
        private readonly CertificateService $certificates,
    ) {}

    /**
     * @throws \InvalidArgumentException
     */
    public function initializePaystack(Model $payable, Club $club, PaymentType $type, string $email, string $callbackUrl): array
    {
        if ($type === PaymentType::PlayerDues) {
            $this->assertPlayerDuesAllowed($payable, $club);
        }

        if ($type === PaymentType::ClubRegistration && $club->is_existing) {
            throw new \InvalidArgumentException('Existing clubs pay the annual renewal only.');
        }

        $slotKey = $this->slotKeyFor($type, $club);
        $amount = $this->amountKobo($type, $club);

        return DB::transaction(function () use ($payable, $club, $type, $amount, $slotKey, $email, $callbackUrl) {
            $existing = Payment::where('payable_type', $payable->getMorphClass())
                ->where('payable_id', $payable->id)
                ->where('club_id', $club->id)
                ->where('type', $type->value)
                ->where('slot_key', $slotKey)
                ->lockForUpdate()
                ->first();

            if ($existing?->status === PaymentStatus::Completed) {
                throw new \InvalidArgumentException('This has already been paid.');
            }

            // A pending checkout retains the amount quoted when it was created,
            // even if an administrator changed the fee before the retry.
            $chargeAmount = $existing?->amount ?? $amount;

            $reference = 'ABCIN-'.Str::upper(Str::random(10));

            if ($existing) {
                // A pending retry re-uses the same row (and slot) but a
                // fresh Paystack reference — Paystack rejects a reference
                // it has already seen, even unpaid.
                $existing->update(['paystack_reference' => $reference]);
                $payment = $existing;
            } else {
                $payment = $payable->payments()->create([
                    'club_id' => $club->id,
                    'type' => $type->value,
                    'slot_key' => $slotKey,
                    'amount' => $amount,
                    'method' => PaymentMethod::Paystack->value,
                    'status' => PaymentStatus::Pending->value,
                    'paystack_reference' => $reference,
                ]);
            }

            // The payer's callback page (PaymentCallbackComponent) has no
            // other way to know which Payment row to verify — Paystack's
            // own redirect only ever appends its own trxref/reference, not
            // our id. Append it to whatever callback_url the frontend
            // supplied before Paystack adds its params on top.
            $separator = str_contains($callbackUrl, '?') ? '&' : '?';
            $callbackUrlWithPaymentId = "{$callbackUrl}{$separator}payment_id={$payment->id}";

            try {
                $data = $this->paystack->initializeTransaction($email, $chargeAmount, $reference, $callbackUrlWithPaymentId);
            } catch (\Throwable $e) {
                if (! $existing) {
                    $payment->delete();
                }

                throw $e;
            }

            Log::info("Paystack payment initialized: {$payment->id} ({$reference})");

            return ['payment' => $payment, 'authorization_url' => $data['authorization_url']];
        });
    }

    /**
     * The missing piece M7 shipped without: a payer-triggered check,
     * called from the frontend's callback page the moment Paystack
     * redirects back — rather than only ever finding out from the
     * webhook. Shares its verification rule with the webhook via
     * applyVerification() so the two can never disagree. A no-op on an
     * already-completed or already-failed payment.
     */
    public function verify(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            /** @var Payment $locked */
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            // Completed is final; Pending and Failed are both re-checked
            // against Paystack — a Failed row can still be genuinely paid
            // if our own earlier read raced an in-flight settlement (see
            // applyVerification()), so the retry button must be able to
            // resurrect it rather than being a permanent dead end.
            if ($locked->status === PaymentStatus::Completed) {
                return $locked;
            }

            $verified = $this->paystack->verifyTransaction($locked->paystack_reference);

            return $this->applyVerification($locked, $verified);
        });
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

        DB::transaction(function () use ($reference) {
            $payment = Payment::where('paystack_reference', $reference)->lockForUpdate()->first();

            if (! $payment || $payment->status === PaymentStatus::Completed) {
                return;
            }

            $verified = $this->paystack->verifyTransaction($reference);

            $this->applyVerification($payment, $verified);
        });
    }

    /**
     * Paystack statuses that mean the transaction is genuinely, permanently
     * over without payment — as opposed to e.g. "processing"/"pending"/
     * "ongoing"/"queued", which mean settlement just hasn't finished yet.
     * Treating those transient states as a hard failure is exactly what
     * caused payments to get stuck "unpaid" forever even after the money
     * went through: once a row was wrongly marked Failed, both verify()
     * and the webhook used to skip it for good.
     *
     * @var list<string>
     */
    private const TERMINAL_FAILURE_STATUSES = ['abandoned', 'failed', 'reversed'];

    /**
     * @param  array<string, mixed>  $verified
     */
    private function applyVerification(Payment $payment, array $verified): Payment
    {
        $status = $verified['status'] ?? null;
        $amountMatches = (int) ($verified['amount'] ?? -1) === $payment->amount;

        if ($status === 'success' && $amountMatches) {
            // Falls through to the completed path below.
        } elseif (in_array($status, self::TERMINAL_FAILURE_STATUSES, true) || ($status === 'success' && ! $amountMatches)) {
            // Freeing slot_key lets a genuine retry claim the same slot.
            $payment->update(['status' => PaymentStatus::Failed->value, 'slot_key' => null]);
            Log::info("Paystack payment failed verification: {$payment->id} (status={$status})");

            return $payment->fresh();
        } else {
            // Transient/ambiguous response (processing, pending, ongoing,
            // queued, or anything else Paystack hasn't settled yet) — leave
            // the row exactly as it was so it can be re-verified later,
            // rather than guessing it failed.
            Log::info("Paystack payment still unsettled: {$payment->id} (status={$status})");

            return $payment->fresh();
        }

        $payment->update(['status' => PaymentStatus::Completed->value, 'completed_at' => now()]);

        if (in_array($payment->type, [PaymentType::ClubRegistration, PaymentType::ClubRenewal], true)) {
            $payment->update(['certificate_path' => $this->certificates->generateForPayment($payment->fresh())]);
        }

        $this->sendReceipt($payment->fresh());

        Log::info("Paystack payment completed: {$payment->id}");

        return $payment->fresh();
    }

    /**
     * Honors the same filters as ledger() (search, club_id, type, date
     * range) — except `status`, which each metric below sets for itself
     * (that's what "total revenue" vs "pending" already means) — so "the
     * breakdown for this search" always matches what the table shows.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     total_revenue: int, pending_payments: int, pending_amount: int, this_month: int,
     *     revenue_by_type: array{club_registration: int, club_renewal: int, player_dues: int},
     *     revenue_by_month: list<array{period: string, amount: int}>,
     * }
     */
    public function summary(array $filters = []): array
    {
        $withStatus = fn (string $status) => $this->filteredQuery([...$filters, 'status' => $status]);

        $revenueByType = $this->filteredQuery([...$filters, 'status' => PaymentStatus::Completed->value])
            ->selectRaw('type, sum(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $months = collect(range(11, 0))->map(fn ($offset) => now()->subMonths($offset)->startOfMonth());

        $revenueByMonth = $months->map(function ($month) use ($filters) {
            $total = $this->filteredQuery([...$filters, 'status' => PaymentStatus::Completed->value])
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->sum('amount');

            return ['period' => $month->format('Y-m'), 'amount' => (int) $total];
        });

        return [
            'total_revenue' => (int) $withStatus(PaymentStatus::Completed->value)->sum('amount'),
            'pending_payments' => $withStatus(PaymentStatus::Pending->value)->count(),
            'pending_amount' => (int) $withStatus(PaymentStatus::Pending->value)->sum('amount'),
            'this_month' => (int) $withStatus(PaymentStatus::Completed->value)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('amount'),
            'revenue_by_type' => [
                'club_registration' => (int) ($revenueByType[PaymentType::ClubRegistration->value] ?? 0),
                'club_renewal' => (int) ($revenueByType[PaymentType::ClubRenewal->value] ?? 0),
                'player_dues' => (int) ($revenueByType[PaymentType::PlayerDues->value] ?? 0),
            ],
            'revenue_by_month' => $revenueByMonth->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function ledger(array $filters): LengthAwarePaginator
    {
        return $this->filteredQuery($filters)
            ->latest()
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Every row matching the ledger's filters, unpaginated — the CSV
     * export needs all of them, not just one page.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Payment>
     */
    public function exportRows(array $filters): Collection
    {
        return $this->filteredQuery($filters)->with(['club', 'payable'])->latest()->get();
    }

    /**
     * The ledger's filter set, shared with summary() and export() so the
     * three can never drift — "the breakdown for this search" and "the CSV
     * for this search" must always mean the same rows as the table itself.
     *
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        return Payment::query()
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['club_id'] ?? null, fn ($q, $v) => $q->where('club_id', $v))
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('paystack_reference', 'like', "%{$search}%")
                        ->orWhereHas('club', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                        ->orWhereHasMorph('payable', [Club::class, Player::class], fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
    }

    /**
     * Every club gets one calendar month before its first ABCIN fee is due,
     * so a newly approved club can start operating without a pay-now prompt
     * on day one. After this grace window the normal standing rules apply.
     */
    public const FEE_GRACE_MONTHS = 1;

    /** When a club's unpaid registration fee falls due (one month after registration). */
    public function registrationFeeDueDate(Club $club): ?CarbonImmutable
    {
        if ($this->hasPaidRegistration($club)) {
            return null;
        }

        return $this->feeGraceEndsAt($club);
    }

    /** End of the one-month grace window counted from the club's registration date. */
    public function feeGraceEndsAt(Club $club): ?CarbonImmutable
    {
        $anchor = $club->registration_date ?? $club->created_at;

        return $anchor
            ? CarbonImmutable::parse($anchor)->addMonthNoOverflow()->startOfDay()
            : null;
    }

    /** True while the club is still inside its initial one-month fee grace window. */
    public function isWithinFeeGracePeriod(Club $club): bool
    {
        if ($this->hasPaidRegistration($club)) {
            if (! $club->is_existing) {
                return false;
            }

            $hasRenewal = $club->payments()
                ->where('type', PaymentType::ClubRenewal->value)
                ->where('status', PaymentStatus::Completed->value)
                ->exists();

            if ($hasRenewal) {
                return false;
            }
        }

        $dueAt = $this->hasPaidRegistration($club)
            ? $this->renewalDueDate($club)
            : $this->registrationFeeDueDate($club);

        return $dueAt !== null && $dueAt->isFuture();
    }

    /** When a club last renewed (or registered, if never renewed), plus a year — unless it's an existing club that has never paid a renewal here, which is due after its one-month grace window (ABCIN has no record of when it last actually renewed). */
    public function renewalDueDate(Club $club): ?CarbonImmutable
    {
        $lastRenewal = $club->payments()
            ->where('type', PaymentType::ClubRenewal->value)
            ->where('status', PaymentStatus::Completed->value)
            ->latest('completed_at')
            ->first();

        if (! $lastRenewal && $club->is_existing) {
            return $this->feeGraceEndsAt($club);
        }

        $anchor = $lastRenewal?->completed_at ?? $club->registration_date;

        return $anchor ? CarbonImmutable::parse($anchor)->addYear() : null;
    }

    /**
     * The most recent completed registration/renewal payment — whichever
     * certificate the club dashboard's fee card should currently offer.
     */
    public function latestCertificatePayment(Club $club): ?Payment
    {
        return $club->payments()
            ->whereIn('type', [PaymentType::ClubRegistration->value, PaymentType::ClubRenewal->value])
            ->where('status', PaymentStatus::Completed->value)
            ->latest('completed_at')
            ->first();
    }

    /**
     * CR-9 — a club ABCIN already knew about (loaded from the roster, or
     * added by an admin) never owes the ₦60,000 registration fee; its
     * registration is treated as already paid from day one, and it goes
     * straight to the ₦50,000 annual renewal like any other year.
     */
    public function hasPaidRegistration(Club $club): bool
    {
        if ($club->is_existing) {
            return true;
        }

        return $club->payments()
            ->where('type', PaymentType::ClubRegistration->value)
            ->where('status', PaymentStatus::Completed->value)
            ->exists();
    }

    /**
     * CR-8 — a club with an unpaid registration or an overdue renewal is
     * read-only everywhere except paying and viewing its own data; see
     * ClubPolicy::act() for where this gate is actually applied.
     */
    public function isInGoodStanding(Club $club): bool
    {
        return $this->standingReason($club) === null;
    }

    /** @return 'registration_unpaid'|'renewal_overdue'|null */
    public function standingReason(Club $club): ?string
    {
        if (! $this->hasPaidRegistration($club)) {
            $dueAt = $this->registrationFeeDueDate($club);

            if ($dueAt !== null && ! $dueAt->isFuture()) {
                return 'registration_unpaid';
            }

            return null;
        }

        $dueAt = $this->renewalDueDate($club);

        if ($dueAt !== null && ! $dueAt->isFuture()) {
            return 'renewal_overdue';
        }

        return null;
    }

    private function amountKobo(PaymentType $type, Club $club): int
    {
        return match ($type) {
            PaymentType::ClubRegistration => app(PlatformSettings::class)->amount('club_registration_fee'),
            PaymentType::ClubRenewal => app(PlatformSettings::class)->amount('club_renewal_fee'),
            PaymentType::PlayerDues => (int) ($club->dues_amount_kobo ?: 0),
            PaymentType::EventFee => throw new \InvalidArgumentException('Event fees are not available yet.'),
        };
    }

    /**
     * The "slot" a payment occupies — the unique index on this plus
     * (payable, club, type) is the whole double-payment defence.
     */
    private function slotKeyFor(PaymentType $type, Club $club): string
    {
        return match ($type) {
            PaymentType::ClubRegistration => 'once',
            PaymentType::ClubRenewal => now()->format('Y'),
            PaymentType::PlayerDues => $this->currentDuesSlotKey($club),
            PaymentType::EventFee => throw new \InvalidArgumentException('Event fees are not available yet.'),
        };
    }

    /** The dues period a player's payment right now would land in, per the club's own cadence. */
    public function currentDuesSlotKey(Club $club): string
    {
        return match ($club->dues_cadence) {
            DuesCadence::Monthly => now()->format('Y-m'),
            DuesCadence::Quarterly => now()->format('Y').'-Q'.now()->quarter,
            DuesCadence::Yearly => now()->format('Y'),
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

        if (($club->dues_amount_kobo ?: 0) <= 0) {
            throw new \InvalidArgumentException('This club has not set a due amount — nothing to pay.');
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
