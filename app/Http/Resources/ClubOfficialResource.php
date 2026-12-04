<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ClubOfficial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
            'phone' => $this->phone,
            'address' => $this->address,
            // Private document — fetch it from
            // GET /clubs/{club}/officials/{official}/media/id-document/base64.
            'has_id_document' => $this->id_document_path !== null,
        ];
    }
}
