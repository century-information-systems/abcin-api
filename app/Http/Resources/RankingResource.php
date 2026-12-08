<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Player;
use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of a computed leaderboard — see RankingService::paginatedLeaderboard.
 * `$this->resource` is the plain array shape that service builds, not an
 * Eloquent model, so this reaches into it directly rather than mixing in @mixin.
 */
class RankingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Player $player */
        $player = $this->resource['player'];

        return [
            'rank' => $this->resource['rank'],
            'player' => [
                'id' => $player->id,
                'name' => $player->name,
                'player_code' => $player->player_code,
                'category' => $player->category?->value,
                'club' => $player->primaryClub()?->name,
                'photo_url' => app(FileStorageService::class)->publicUrl($player->photo_path),
            ],
            'points' => $this->resource['points'],
            'delta' => $this->resource['delta'],
            'recent_moves' => $this->resource['recent_moves'],
        ];
    }
}
