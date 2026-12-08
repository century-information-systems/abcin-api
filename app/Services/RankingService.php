<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MatchOutcome;
use App\Enums\PlayerCategory;
use App\Models\MatchResult;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rankings are never stored — every read aggregates `match_results` live,
 * grouped by player within a category. This keeps a rank or a movement
 * delta from ever drifting out of sync with the match history that
 * produced it; the cost is a couple of extra aggregate queries per read,
 * which is cheap at ABCIN's scale.
 */
class RankingService
{
    private const MOVEMENT_WINDOW_DAYS = 30;

    private const RECENT_MOVES_LIMIT = 5;

    /**
     * One page of the leaderboard "as of now", each row carrying its
     * 30-day rank movement and its last few matches.
     *
     * @return array{data: list<array{rank: int, player: Player, points: int, delta: int|null, recent_moves: list<array{opponent: string, points: int, result: string}>}>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     */
    public function paginatedLeaderboard(PlayerCategory $category, int $page, int $perPage): array
    {
        $current = $this->leaderboard($category);
        $previous = $this->leaderboard($category, now()->subDays(self::MOVEMENT_WINDOW_DAYS));
        $previousPositions = [];
        foreach ($previous as $position => $row) {
            $previousPositions[$row['player_id']] = $position + 1;
        }

        $total = count($current);
        $slice = array_slice($current, ($page - 1) * $perPage, $perPage);

        $players = Player::with('memberships.club')
            ->find(array_column($slice, 'player_id'))
            ->keyBy('id');

        $data = [];
        foreach ($slice as $index => $row) {
            $player = $players->get($row['player_id']);

            if (! $player) {
                continue; // the player was deleted after the match results were recorded
            }

            $rank = ($page - 1) * $perPage + $index + 1;
            $previousRank = $previousPositions[$row['player_id']] ?? null;

            $data[] = [
                'rank' => $rank,
                'player' => $player,
                'points' => $row['total'],
                // Positive = moved up (fewer = better rank), matching the
                // frontend's existing worldDelta convention.
                'delta' => $previousRank !== null ? $previousRank - $rank : null,
                'recent_moves' => $this->recentMoves($player),
            ];
        }

        return [
            'data' => $data,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return list<array{player_id: int, total: int}>
     */
    private function leaderboard(PlayerCategory $category, ?Carbon $asOf = null): array
    {
        return MatchResult::query()
            ->where('category', $category->value)
            ->when($asOf, fn ($query, $cutoff) => $query->where('played_on', '<=', $cutoff))
            ->selectRaw('player_id, SUM(points) as total')
            ->groupBy('player_id')
            ->orderByDesc('total')
            ->orderBy('player_id') // stable tiebreak so equal-points players don't reorder between calls
            ->get()
            ->map(fn ($row) => ['player_id' => (int) $row->player_id, 'total' => (int) $row->total])
            ->all();
    }

    /**
     * @return list<array{opponent: string, points: int, result: string}>
     */
    private function recentMoves(Player $player): array
    {
        return $player->matchResults()
            ->latest('played_on')
            ->limit(self::RECENT_MOVES_LIMIT)
            ->get(['opponent_name', 'points', 'result'])
            ->map(fn (MatchResult $match) => [
                'opponent' => $match->opponent_name,
                'points' => $match->points,
                'result' => $match->result->value,
            ])
            ->all();
    }

    /** @return LengthAwarePaginator<MatchResult> */
    public function listMatchResults(array $filters): LengthAwarePaginator
    {
        return MatchResult::query()
            ->with(['player', 'opponent', 'recordedBy'])
            ->when($filters['player_id'] ?? null, fn ($query, $id) => $query->where('player_id', $id))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->latest('played_on')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Creates the player's row; if the opponent is also a registered ABCIN
     * player, mirrors the opposite result for them in the same
     * transaction — one entry updates both players' records. Category is
     * always the player's own current category (a snapshot, not a value
     * Technical types in), so a player with no category on file can't be
     * recorded until that's fixed on their profile.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \InvalidArgumentException
     */
    public function recordMatch(array $data, User $recordedBy): MatchResult
    {
        return DB::transaction(function () use ($data, $recordedBy) {
            $player = Player::findOrFail($data['player_id']);
            $opponent = isset($data['opponent_id']) ? Player::find($data['opponent_id']) : null;
            $result = MatchOutcome::from($data['result']);

            if (! $player->category) {
                throw new \InvalidArgumentException('This player has no category on file yet — set one before recording a match.');
            }

            $match = MatchResult::create([
                'player_id' => $player->id,
                'opponent_id' => $opponent?->id,
                'opponent_name' => $opponent?->name ?? $data['opponent_name'],
                'category' => $player->category->value,
                'result' => $result->value,
                'points' => $data['points'],
                'tournament_name' => $data['tournament_name'] ?? null,
                'played_on' => $data['played_on'],
                'recorded_by' => $recordedBy->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($opponent && $opponent->category) {
                MatchResult::create([
                    'player_id' => $opponent->id,
                    'opponent_id' => $player->id,
                    'opponent_name' => $player->name,
                    'category' => $opponent->category->value,
                    'result' => $result->opposite()->value,
                    'points' => $data['opponent_points'] ?? 0,
                    'tournament_name' => $data['tournament_name'] ?? null,
                    'played_on' => $data['played_on'],
                    'recorded_by' => $recordedBy->id,
                    'notes' => $data['notes'] ?? null,
                ]);
            }

            Log::info("Match result recorded: {$match->id} (player {$player->id} vs {$match->opponent_name})");

            return $match->load(['player', 'opponent', 'recordedBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMatchResult(MatchResult $match, array $data): MatchResult
    {
        $match->update($data);

        Log::info("Match result updated: {$match->id}");

        return $match->fresh(['player', 'opponent', 'recordedBy']);
    }

    public function deleteMatchResult(MatchResult $match): void
    {
        $match->delete();

        Log::info("Match result deleted: {$match->id}");
    }
}
