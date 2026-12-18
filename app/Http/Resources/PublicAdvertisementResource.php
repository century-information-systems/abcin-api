<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Advertisement;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public shape of a live advert: only what the site needs to draw it.
 * No notes, dates, priority or storage paths.
 *
 * @mixin Advertisement
 */
class PublicAdvertisementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $files = app(FileStorageService::class);

        return [
            'id' => $this->id,
            'placement' => $this->placement->value,
            'alt_text' => $this->alt_text,
            'image_url' => $files->publicUrl($this->image_path),
            'mobile_image_url' => $files->publicUrl($this->mobile_image_path),
            'link_url' => $this->link_url,
            'priority' => $this->priority, // lets the site weight its random pick
        ];
    }
}
