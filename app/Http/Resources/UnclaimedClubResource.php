<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Club;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The registration form's pick-list entry for an imported-but-unclaimed
 * club — deliberately just enough to find the right one in a dropdown.
 *
 * @mixin Club
 */
class UnclaimedClubResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'state' => $this->state,
        ];
    }
}
