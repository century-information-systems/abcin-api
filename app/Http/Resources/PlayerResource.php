<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Player;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Player
 */
class PlayerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player_code' => $this->player_code,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'nin' => $this->nin,
            'category' => $this->category?->value,
            'status' => $this->status,
            'photo_url' => app(FileStorageService::class)->publicUrl($this->photo_path),
            'verified_at' => $this->verified_at?->toISOString(),
            // The NIMC check behind verification. Status only — the biographic
            // data it was based on stays server-side (see the migration).
            'nin_verified_at' => $this->nin_verified_at?->toISOString(),
            'nin_verification_status' => $this->nin_verification_status,
            'memberships' => MemberResource::collection($this->whenLoaded('memberships')),
            // The linked login account — set for every player once
            // PlayerImportService/createForUser links one. account_* mirror
            // the User's own email/phone, which can differ from the
            // player-profile fields above.
            'has_login' => $this->user_id !== null,
            'account_email' => $this->whenLoaded('user', fn () => $this->user?->email),
            'account_phone' => $this->whenLoaded('user', fn () => $this->user?->phone),
            'must_change_password' => $this->whenLoaded('user', fn () => $this->user?->must_change_password ?? false),
        ];
    }
}
