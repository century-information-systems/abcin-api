<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Advertisement;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One advert as the admin page sees it, internal notes included. The
 * public site gets {@see PublicAdvertisementResource} instead.
 *
 * @mixin Advertisement
 */
class AdvertisementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $files = app(FileStorageService::class);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'advertiser' => $this->advertiser,
            'placement' => $this->placement->value,
            'placement_label' => $this->placement->label(),
            'image_url' => $files->publicUrl($this->image_path),
            'mobile_image_url' => $files->publicUrl($this->mobile_image_path),
            'alt_text' => $this->alt_text,
            'link_url' => $this->link_url,
            // The Lagos calendar days the admin typed, plus the exact UTC instants.
            'starts_on' => $this->starts_at->copy()->setTimezone(Advertisement::TIMEZONE)->toDateString(),
            'ends_on' => $this->ends_at->copy()->setTimezone(Advertisement::TIMEZONE)->toDateString(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'status' => $this->status(),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
