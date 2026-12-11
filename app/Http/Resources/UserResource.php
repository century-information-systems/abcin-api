<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->primaryRoleName(),
            'status' => $this->status,
            'must_change_password' => $this->must_change_password,
            // Club accounts: the club they manage (load 'club' to include it).
            'club' => new ClubResource($this->whenLoaded('club')),
            // Player accounts: their player profile (load 'player' to include it).
            'player' => new PlayerResource($this->whenLoaded('player')),
            // Coordinator accounts: which zone they're scoped to (load 'coordinator' to include it).
            'coordinator' => $this->whenLoaded('coordinator', fn () => $this->coordinator ? [
                'id' => $this->coordinator->id,
                'zone' => $this->coordinator->zone,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
