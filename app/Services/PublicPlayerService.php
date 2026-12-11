<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\Zone;
use App\Models\Player;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Public, logged-out-visible player directory. Only verified players
 * (`status = active`, which is what PlayerService::verify() sets) with a
 * minted player_code are listed; see PublicPlayerResource and
 * PublicPlayerProfileResource for exactly what is exposed.
 */
class PublicPlayerService
{
    /**
     * GET /public/players?search=&category=&club=&zone=&per_page=
     *
     * @param  array{search?: string|null, category?: string|null, club?: string|null, zone?: string|null, per_page?: int|null}  $filters
     */
    public function publicList(array $filters): LengthAwarePaginator
    {
        return Player::query()
            ->where('status', 'active')
            ->whereNotNull('player_code')
            ->with($this->memberships())
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('player_code', 'like', "%{$search}%"));
            })
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['club'] ?? null, fn ($query, string $club) => $query->whereHas(
                'memberships',
                fn ($m) => $m->where('status', MembershipStatus::Approved->value)
                    ->whereHas('club', fn ($c) => $c->where('club_code', $club)),
            ))
            ->when($filters['zone'] ?? null, function ($query, string $zone) {
                $zoneEnum = Zone::tryFrom($zone);

                if ($zoneEnum === null) {
                    return;
                }

                $query->whereHas(
                    'memberships',
                    fn ($m) => $m->where('status', MembershipStatus::Approved->value)
                        ->whereHas('club', fn ($c) => $c->whereIn('state', $zoneEnum->states())),
                );
            })
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 24);
    }

    /**
     * GET /public/players/{player_code}
     */
    public function publicShow(string $playerCode): Player
    {
        return Player::query()
            ->where('status', 'active')
            ->where('player_code', $playerCode)
            ->with($this->memberships())
            ->with(['matchResults' => fn ($query) => $query
                ->orderByDesc('played_on')
                ->orderByDesc('id')
                ->limit(20)])
            ->firstOrFail();
    }

    /**
     * Aggregate win/loss record for a player's public profile.
     *
     * @return array{wins: int, losses: int, points: int, matches: int}
     */
    public function record(Player $player): array
    {
        $wins = $player->matchResults()->where('result', 'win')->count();
        $losses = $player->matchResults()->where('result', 'loss')->count();

        return [
            'wins' => $wins,
            'losses' => $losses,
            'matches' => $wins + $losses,
            'points' => (int) $player->matchResults()->sum('points'),
        ];
    }

    /**
     * Approved memberships with their club eager-loaded — everything the
     * public profile needs to show where a player has played.
     *
     * @return array<string, \Closure>
     */
    private function memberships(): array
    {
        return ['memberships' => fn ($query) => $query
            ->where('status', MembershipStatus::Approved->value)
            ->with('club')
            ->orderBy('id')];
    }
}
