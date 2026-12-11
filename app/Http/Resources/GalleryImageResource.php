<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\GalleryImage;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One gallery photo — the same shape for the public page and the Content
 * Manager's manager (same reasoning as LeaderResource).
 *
 * @mixin GalleryImage
 */
class GalleryImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'imageUrl' => app(FileStorageService::class)->publicUrl($this->image_path),
            'alt' => $this->alt,
            'caption' => $this->caption,
            'event' => $this->event,
            'year' => $this->year,
            'collection' => $this->collection,
            'sort_order' => $this->sort_order,
            'is_published' => $this->is_published,
        ];
    }
}
