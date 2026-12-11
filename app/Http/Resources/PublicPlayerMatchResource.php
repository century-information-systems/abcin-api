<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MatchResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of a player's public match record. Opponent names are shown,
 * never the opponent's player_code or account details.
 *
 * @mixin MatchResult
 */
class PublicPlayerMatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'opponent_name' => $this->opponent_name,
            'category' => $this->category?->value,
            'result' => $this->result?->value,
            'points' => $this->points,
            'tournament_name' => $this->tournament_name,
            'played_on' => $this->played_on?->toDateString(),
        ];
    }
}
