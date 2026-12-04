<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Club;
use App\Services\FileStorageService;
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
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
