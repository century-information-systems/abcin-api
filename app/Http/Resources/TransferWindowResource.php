<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TransferWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TransferWindow
 */
class TransferWindowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $now = now();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'opens_at' => $this->opens_at->toISOString(),
            'closes_at' => $this->closes_at->toISOString(),
            'is_open' => $this->opens_at->lte($now) && $this->closes_at->gte($now),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
