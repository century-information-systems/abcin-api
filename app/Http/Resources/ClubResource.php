<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Club;
use App\Services\FileStorageService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Club
 */
class ClubResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'club_code' => $this->club_code,
            'name' => $this->name,
            'address' => $this->address,
            'state' => $this->state,
            'status' => $this->status->value,
            'chairman_name' => $this->chairman_name,
            'registration_date' => $this->registration_date?->toDateString(),
            'logo_url' => app(FileStorageService::class)->publicUrl($this->logo_path),
            // Private document — fetch it from GET /clubs/{id}/media/cac/base64.
            'has_cac_document' => $this->cac_document_path !== null,
            'members_count' => $this->whenCounted('members_count'),
            'officials' => ClubOfficialResource::collection($this->whenLoaded('officials')),
            // M7 — kobo, null/0 means dues are off for this club's players.
            'dues_amount_kobo' => $this->dues_amount_kobo,
            'dues_cadence' => $this->dues_cadence->value,
            // CR-9 — a club ABCIN already knew about never owes the
            // ₦60,000 registration fee.
            'is_existing' => $this->is_existing,
            // An imported club with no login yet — Clubs Management offers
            // "Register" instead of the usual View/Suspend actions.
            'is_claimed' => $this->user_id !== null,
            'registration_fee_paid' => app(PaymentService::class)->hasPaidRegistration($this->resource),
            'registration_fee_due_at' => app(PaymentService::class)->registrationFeeDueDate($this->resource)?->toDateString(),
            // Clubs get one calendar month before their first fee is due;
            // these two fields let the dashboard avoid a pay-now prompt
            // during that grace window.
            'fee_grace_ends_at' => app(PaymentService::class)->feeGraceEndsAt($this->resource)?->toDateString(),
            'fee_grace_active' => app(PaymentService::class)->isWithinFeeGracePeriod($this->resource),
            'renewal_due_at' => app(PaymentService::class)->renewalDueDate($this->resource)?->toDateString(),
            // CR-8 — an overdue club is read-only everywhere except paying
            // and viewing; `standing_reason` drives the UI's explanation.
            'in_good_standing' => app(PaymentService::class)->isInGoodStanding($this->resource),
            'standing_reason' => app(PaymentService::class)->standingReason($this->resource),
            // Whichever completed registration/renewal payment is most
            // recent — the one the dashboard's certificate card offers.
            'certificate_payment_id' => app(PaymentService::class)->latestCertificatePayment($this->resource)?->id,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
