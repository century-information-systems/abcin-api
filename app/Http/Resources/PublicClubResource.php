<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Club;
use App\Services\FileStorageService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * CR-11 — the public, logged-out-visible view of a club. Deliberately
 * narrow: no CAC document, phone numbers, ID documents, email, or
 * payment figures — only what a prospective member or visitor should
 * see. Excos (CR-12) are included when the officials relation is
 * eager-loaded; see ClubService::publicShow().
 *
 * @mixin Club
 */
class PublicClubResource extends JsonResource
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
            'state' => $this->state,
            'chairman_name' => $this->chairman_name,
            'registration_date' => $this->registration_date?->toDateString(),
            'logo_url' => app(FileStorageService::class)->publicUrl($this->logo_path),
            'members_count' => $this->whenCounted('members_count'),
            'in_good_standing' => app(PaymentService::class)->isInGoodStanding($this->resource),
            'excos' => PublicClubOfficialResource::collection($this->whenLoaded('officials')),
        ];
    }
}
