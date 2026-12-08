<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ClubOfficial;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * CR-12 — an exco as shown on the public club page: name, role/title and
 * photo only. Phone and address stay private to the club dashboard (see
 * ClubOfficialResource); the collection this wraps should already be
 * filtered to `show_publicly` rows — see ClubService::publicShow().
 *
 * @mixin ClubOfficial
 */
class PublicClubOfficialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role->value,
            'title' => $this->title,
            'photo_url' => app(FileStorageService::class)->publicUrl($this->photo_path),
        ];
    }
}
