<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Membership;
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
            'joined_at' => $this->created_at?->toISOString(),
            'player' => new PlayerResource($this->whenLoaded('player')),
        ];
    }
}
