<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ClubOfficial;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The club dashboard's own view of an exco — includes everything,
 * private fields too. See PublicClubOfficialResource for the public page.
 *
 * @mixin ClubOfficial
 */
class ClubOfficialResource extends JsonResource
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
            'phone' => $this->phone,
            'address' => $this->address,
            'photo_url' => app(FileStorageService::class)->publicUrl($this->photo_path),
            'sort_order' => $this->sort_order,
            'show_publicly' => $this->show_publicly,
            // Private document — fetch it from
            // GET /clubs/{club}/officials/{official}/media/id-document/base64.
            'has_id_document' => $this->id_document_path !== null,
        ];
    }
}
