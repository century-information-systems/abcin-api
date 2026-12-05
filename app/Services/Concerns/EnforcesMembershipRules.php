<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Models\Club;
use App\Models\Player;

/**
 * The one-primary-club rule (a player has at most one ACTIVE primary and one
 * ACTIVE secondary club, and can't join the same club twice) lives here only
 * — a rejected membership stays in the table (M5) but must not count toward
 * it, or a rejection would permanently block that player from ever
 * requesting that type again, anywhere. Shared by ClubService::addMember (a
 * club adding a member) and PlayerService::requestMembership (a player
 * asking to join one), so the message is identical from both directions.
 */
trait EnforcesMembershipRules
{
    /**
     * @throws \InvalidArgumentException
     */
    protected function assertCanJoin(Player $player, Club $club, MembershipType $type): void
    {
        $alreadyAtThisClub = $player->memberships()
            ->where('club_id', $club->id)
            ->where('status', '!=', MembershipStatus::Rejected)
            ->exists();

        if ($alreadyAtThisClub) {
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
            ->where('status', '!=', MembershipStatus::Rejected)
            ->when($ignoreMembershipId, fn ($q) => $q->whereKeyNot($ignoreMembershipId))
            ->exists();

        if ($taken) {
            throw new \InvalidArgumentException("This player already has a {$type->value} club.");
        }
    }
}
