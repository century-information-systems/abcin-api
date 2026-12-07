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
            'memberships' => MemberResource::collection($this->whenLoaded('memberships')),
        ];
    }
}
