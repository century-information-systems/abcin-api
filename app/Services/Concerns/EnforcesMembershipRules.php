<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use App\Enums\MembershipType;
use App\Models\Club;
use App\Models\Player;

/**
 * The one-primary-club rule (a player has at most one primary and one
 * secondary club, and can't join the same club twice) is also enforced by a
 * unique index on the memberships table — that index is what actually
 * guarantees it, this is only the readable-message half. Shared by
 * ClubService::addMember (a club adding a member) and
 * PlayerService::requestMembership (a player asking to join one), so the
 * message is identical from both directions.
 */
trait EnforcesMembershipRules
{
    /**
     * @throws \InvalidArgumentException
     */
    protected function assertCanJoin(Player $player, Club $club, MembershipType $type): void
    {
        if ($player->memberships()->where('club_id', $club->id)->exists()) {
            throw new \InvalidArgumentException('This player is already a member of this club.');
        }

        $this->assertTypeFree($player, $type);
    }

    /**
     * @throws \InvalidArgumentException
     */
    protected function assertTypeFree(Player $player, MembershipType $type, ?int $ignoreMembershipId = null): void
    {
        $taken = $player->memberships()
            ->where('type', $type)
            ->when($ignoreMembershipId, fn ($q) => $q->whereKeyNot($ignoreMembershipId))
            ->exists();

        if ($taken) {
            throw new \InvalidArgumentException("This player already has a {$type->value} club.");
        }
    }
}
