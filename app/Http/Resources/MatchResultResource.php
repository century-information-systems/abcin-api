<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MatchResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MatchResult
 */
class MatchResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player' => [
                'id' => $this->player->id,
                'name' => $this->player->name,
                'player_code' => $this->player->player_code,
            ],
            'opponent_id' => $this->opponent_id,
            'opponent_name' => $this->opponent_name,
            'category' => $this->category->value,
            'result' => $this->result->value,
            'points' => $this->points,
            'tournament_name' => $this->tournament_name,
            'played_on' => $this->played_on->toDateString(),
            'recorded_by' => $this->recordedBy->name,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
