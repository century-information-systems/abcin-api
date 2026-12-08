<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Leader;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One shared shape for both the public page and the Content Manager's
 * own list — nothing here is sensitive (same reasoning as NewsArticleResource).
 *
 * @mixin Leader
 */
class LeaderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'group' => $this->group->value,
            'position' => $this->position,
            'photo_url' => app(FileStorageService::class)->publicUrl($this->photo_path),
            'bio' => $this->bio,
            'term_start' => $this->term_start?->toDateString(),
            'term_end' => $this->term_end?->toDateString(),
            'sort_order' => $this->sort_order,
            'is_published' => $this->is_published,
        ];
    }
}
