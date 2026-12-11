<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\MembershipType;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The public, logged-out-visible view of a player. Deliberately narrow: no
 * email, phone, NIN, date of birth, login account or payment data — only
 * what a visitor browsing the ABCIN player directory should see. The club
 * is the player's approved primary club (or their first approved club).
 *
 * @mixin Player
 */
class PublicPlayerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $club = $this->publicClub();

        return [
            'player_code' => $this->player_code,
            'name' => $this->name,
            'photo_url' => app(FileStorageService::class)->publicUrl($this->photo_path),
            'category' => $this->category?->value,
            'gender' => $this->gender,
            'verified_year' => $this->verified_at?->format('Y'),
            'club' => $club ? [
                'id' => $club->id,
                'club_code' => $club->club_code,
                'name' => $club->name,
                'state' => $club->state,
                'logo_url' => app(FileStorageService::class)->publicUrl($club->logo_path),
            ] : null,
        ];
    }

    /** The approved primary club, falling back to any approved club. */
    protected function publicClub(): ?Club
    {
        if (! $this->resource->relationLoaded('memberships')) {
            return null;
        }

        /** @var Collection<int, Membership> $memberships */
        $memberships = $this->resource->memberships;

        $primary = $memberships->first(fn (Membership $m) => $m->type === MembershipType::Primary);

        return ($primary ?? $memberships->first())?->club;
    }
}
