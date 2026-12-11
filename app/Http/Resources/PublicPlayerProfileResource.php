<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Membership;
use App\Services\PublicPlayerService;
use Illuminate\Http\Request;

/**
 * The public player profile: the directory card plus the player's approved
 * club history and recent match record.
 */
class PublicPlayerProfileResource extends PublicPlayerResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'record' => app(PublicPlayerService::class)->record($this->resource),
            'memberships' => $this->publicMemberships(),
            'recent_results' => PublicPlayerMatchResource::collection($this->whenLoaded('matchResults')),
        ]);
    }

    /**
     * Approved memberships only, without the internal membership ids or the
     * rejecting/approving reviewer.
     *
     * @return list<array<string, mixed>>
     */
    private function publicMemberships(): array
    {
        if (! $this->resource->relationLoaded('memberships')) {
            return [];
        }

        return $this->resource->memberships
            ->map(fn (Membership $membership) => [
                'club_code' => $membership->club?->club_code,
                'club_name' => $membership->club?->name,
                'state' => $membership->club?->state,
                'type' => $membership->type?->value,
                'approved_at' => $membership->approved_at?->toDateString(),
            ])
            ->values()
            ->all();
    }
}
