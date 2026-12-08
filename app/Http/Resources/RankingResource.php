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
 * Eloquent model, so this reaches into it directly rather than declaring a
 * model mixin. Values are explicit-cast rather than pulled through a
 * doc-hinted local: Scramble's static analysis resolves cast expressions
 * and model property/method chains, but not docblock hints on a plain
 * array-index assignment, and silently falls back to `string` for those.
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
        $delta = $this->resource['delta'];

        return [
            'rank' => (int) $this->resource['rank'],
            'player' => [
                'id' => (int) $player->id,
                'name' => (string) $player->name,
                'player_code' => $player->player_code === null ? null : (string) $player->player_code,
                'category' => $player->category?->value,
                'club' => $player->primaryClub()?->name,
                'photo_url' => $player->photo_path === null ? null : app(FileStorageService::class)->publicUrl($player->photo_path),
            ],
            'points' => (int) $this->resource['points'],
            'delta' => $delta === null ? null : (int) $delta,
            'recent_moves' => $this->recentMoves(),
        ];
    }

    /**
     * @return list<array{opponent: string, points: int, result: string}>
     */
    private function recentMoves(): array
    {
        $moves = [];

        foreach ($this->resource['recent_moves'] as $move) {
            $moves[] = [
                'opponent' => (string) $move['opponent'],
                'points' => (int) $move['points'],
                'result' => (string) $move['result'],
            ];
        }

        return $moves;
    }
}
