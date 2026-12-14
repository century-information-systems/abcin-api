<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Models\Club;
use App\Models\Player;
use App\Services\TransferWindowService;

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
    protected function assertCanJoin(Player $player, Club $club, MembershipType $type, ?TransferWindowService $windows = null): void
    {
        $alreadyAtThisClub = $player->memberships()
            ->where('club_id', $club->id)
            ->where('status', '!=', MembershipStatus::Rejected)
            ->exists();

        if ($alreadyAtThisClub) {
            throw new \InvalidArgumentException('This player is already a member of this club.');
        }

        // A player's FIRST club is never a "transfer" — only gate it once
        // they already belong somewhere (adding/changing a club from there).
        $hasExistingClub = $player->memberships()->where('status', '!=', MembershipStatus::Rejected)->exists();

        // Onboarding exception: a brand-new player who has only pending
        // requests may pick a secondary club alongside their primary at
        // registration time, even while transfers are closed — nothing is
        // approved yet, so this isn't a transfer.
        $onboardingSecondary = $type === MembershipType::Secondary
            && $player->memberships()->where('status', MembershipStatus::Approved)->doesntExist();

        if ($windows && $hasExistingClub && ! $windows->isOpen() && ! $onboardingSecondary) {
            $next = $windows->next();
            $message = $next
                ? "Club transfers are closed. The next window opens {$next->opens_at->format('d M Y')}."
                : 'Club transfers are closed. No transfer window is currently scheduled.';

            throw new \InvalidArgumentException($message);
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
