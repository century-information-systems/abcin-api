<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Coordinator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Coordinator
 */
class CoordinatorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'zone' => $this->zone,
            'state' => $this->state,
            'email' => $this->email,
            'phone' => $this->phone,
            'bio' => $this->bio,
            'is_claimed' => $this->user_id !== null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
