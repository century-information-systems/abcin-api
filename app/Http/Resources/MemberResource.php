<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of a club's member roster. `id` is the membership id — the
 * {memberId} used by PATCH/DELETE /clubs/{id}/members/{memberId}.
 *
 * @mixin Membership
 */
class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'approved_at' => $this->approved_at?->toISOString(),
            'rejection_reason' => $this->rejection_reason,
            'joined_at' => $this->created_at?->toISOString(),
            'player' => new PlayerResource($this->whenLoaded('player')),
            // Present when a player's own memberships are listed (clubs they
            // belong to); absent on a club's own roster, which already knows
            // which club it's looking at.
            'club' => new ClubResource($this->whenLoaded('club')),
            'dues_paid_current_period' => $this->duesPaidCurrentPeriod(),
        ];
    }

    /** Whether this member has already paid the club's dues for the current cadence period. */
    private function duesPaidCurrentPeriod(): bool
    {
        $club = $this->whenLoaded('club') instanceof Club ? $this->club : null;

        if (! $club || ($club->dues_amount_kobo ?: 0) <= 0) {
            return false;
        }

        $slotKey = app(PaymentService::class)->currentDuesSlotKey($club);

        return Payment::where('payable_type', (new Player)->getMorphClass())
            ->where('payable_id', $this->player_id)
            ->where('club_id', $this->club_id)
            ->where('type', PaymentType::PlayerDues->value)
            ->where('slot_key', $slotKey)
            ->where('status', PaymentStatus::Completed->value)
            ->exists();
    }
}
