<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Models\EventEntry;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentPayment;
use App\Support\TournamentEventCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TournamentService
{
    public function save(array $data, int $actorId, ?Tournament $tournament = null): Tournament
    {
        return DB::transaction(function () use ($data, $actorId, $tournament) {
            $tournament ??= new Tournament;
            $old = $tournament->exists ? $tournament->toArray() : null;
            if ($tournament->exists && $tournament->events()->whereHas('entries')->exists()) {
                foreach (['start_date', 'registration_opens_at', 'registration_closes_at', 'fee_model', 'tournament_fee_kobo', 'max_events_per_player'] as $field) {
                    if (array_key_exists($field, $data) && (string) ($tournament->$field ?? '') !== (string) ($data[$field] ?? '')) {
                        if (in_array($field, ['start_date', 'registration_opens_at', 'registration_closes_at'], true) && $tournament->$field?->equalTo(Carbon::parse($data[$field]))) {
                            continue;
                        }
                        throw new \DomainException('Tournament dates, fees and entry limits cannot change after players enter.');
                    }
                }
            }
            $name = $data['name'] ?? $tournament->name;
            $slug = Str::slug($name);
            if (! $tournament->exists || $name !== $tournament->name) {
                $base = $slug;
                $suffix = 2;
                while (Tournament::where('slug', $slug)->whereKeyNot($tournament->id ?? 0)->exists()) {
                    $slug = $base.'-'.$suffix++;
                }
            } else {
                $slug = $tournament->slug;
            }
            $tournament->fill(collect($data)->except('events')->all());
            if ($tournament->fee_model === 'per_tournament' && $tournament->tournament_fee_kobo < 1) {
                throw new \DomainException('Set a positive tournament fee.');
            }
            $tournament->slug = $slug;
            $tournament->created_by ??= $actorId;
            $tournament->save();

            if (array_key_exists('events', $data)) {
                $catalog = TournamentEventCatalog::all();
                $codes = [];
                foreach ($data['events'] as $eventData) {
                    if ($tournament->fee_model === 'per_event' && ($eventData['fee_kobo'] ?? 0) < 1) {
                        throw new \DomainException('Set a positive fee for every paid event.');
                    }
                    $code = $eventData['code'];
                    $codes[] = $code;
                    $definition = $catalog[$code];
                    $event = $tournament->events()->firstOrNew(['code' => $code]);
                    if ($event->exists && $event->entries()->exists() && ($event->format !== $eventData['format'] || $event->capacity !== ($eventData['capacity'] ?? null))) {
                        throw new \DomainException('An event with entries cannot change format or capacity.');
                    }
                    $event->fill($definition + [
                        'format' => $eventData['format'],
                        'capacity' => $eventData['capacity'] ?? null,
                        'fee_kobo' => $eventData['fee_kobo'] ?? 0,
                    ]);
                    $event->save();
                }
                $removing = $tournament->events()->whereNotIn('code', $codes)->get();
                foreach ($removing as $event) {
                    if ($event->entries()->exists()) {
                        throw new \DomainException('An event with entries cannot be removed.');
                    }
                    $event->delete();
                }
            }
            $this->audit($tournament, $actorId, $old ? 'tournament.updated' : 'tournament.created', $old, $tournament->fresh()->toArray());

            return $tournament->load('events');
        });
    }

    public function enter(TournamentEvent $event, Player $player, ?Player $partner): EventEntry
    {
        return DB::transaction(function () use ($event, $player, $partner) {
            $event = TournamentEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $tournament = $event->tournament;
            if ($tournament->status !== 'published' || $tournament->registration_closed_at || now()->lt($tournament->registration_opens_at) || now()->gt($tournament->registration_closes_at)) {
                throw new \DomainException('Registration is not open.');
            }
            if ($event->side_size === 2 && (! $partner || $partner->id === $player->id)) {
                throw new \DomainException('Choose a different registered partner.');
            }
            if ($event->side_size === 1 && $partner) {
                throw new \DomainException('This is a singles event.');
            }
            foreach (array_filter([$player, $partner]) as $entrant) {
                $this->assertEligible($entrant, $event, $tournament);
                $duplicate = EventEntry::query()->whereHas('event', fn ($query) => $query->where('tournament_id', $tournament->id))
                    ->whereNotIn('status', ['rejected', 'withdrawn'])
                    ->where(fn ($query) => $query->where('player_id', $entrant->id)->orWhere('partner_id', $entrant->id));
                if ((clone $duplicate)->where('tournament_event_id', $event->id)->exists()) {
                    throw new \DomainException('A player is already entered in this event.');
                }
                if ($tournament->max_events_per_player && $duplicate->count() >= $tournament->max_events_per_player) {
                    throw new \DomainException('The tournament event limit has been reached.');
                }
            }
            if ($event->gender_rule === 'mixed' && $partner && $player->gender === $partner->gender) {
                throw new \DomainException('Mixed doubles requires players of different genders.');
            }
            $active = $event->entries()->whereIn('status', ['awaiting_partner', 'payment_due', 'pending_review', 'approved'])->count();
            $status = $event->capacity !== null && $active >= $event->capacity ? 'waitlisted' : ($partner ? 'awaiting_partner' : 'payment_due');
            $entry = $event->entries()->create(['player_id' => $player->id, 'partner_id' => $partner?->id, 'status' => $status]);
            $this->refreshPaymentState($entry);

            return $entry->fresh(['player', 'partner', 'event']);
        });
    }

    public function accept(EventEntry $entry, Player $partner): EventEntry
    {
        if ($entry->partner_id !== $partner->id || $entry->status !== 'awaiting_partner') {
            throw new \DomainException('This invitation is not available.');
        }
        $entry->update(['partner_accepted_at' => now()]);
        $this->refreshPaymentState($entry);

        return $entry->fresh();
    }

    public function refreshPaymentState(EventEntry $entry): void
    {
        if (in_array($entry->status, ['waitlisted', 'approved', 'rejected', 'withdrawn'], true)) {
            return;
        }
        if ($entry->partner_id && ! $entry->partner_accepted_at) {
            $entry->update(['status' => 'awaiting_partner']);

            return;
        }
        $tournament = $entry->event->tournament;
        $paid = $tournament->fee_model === 'free';
        if (! $paid) {
            $ids = array_filter([$entry->player_id, $entry->partner_id]);
            $paid = TournamentPayment::where('tournament_id', $tournament->id)
                ->where('tournament_event_id', $tournament->fee_model === 'per_event' ? $entry->tournament_event_id : null)
                ->whereIn('player_id', $ids)->where('status', 'completed')->count() === count($ids);
        }
        if ($paid && $tournament->fee_model !== 'free') {
            TournamentPayment::where('tournament_id', $tournament->id)
                ->where('tournament_event_id', $tournament->fee_model === 'per_event' ? $entry->tournament_event_id : null)
                ->whereIn('player_id', array_filter([$entry->player_id, $entry->partner_id]))
                ->where('status', 'completed')->update(['refund_review_required' => false]);
        }
        $entry->update(['status' => $paid ? 'pending_review' : 'payment_due']);
    }

    public function review(EventEntry $entry, bool $approve, int $actorId, ?string $reason): EventEntry
    {
        return DB::transaction(function () use ($entry, $approve, $actorId, $reason) {
            $entry = EventEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($approve && $entry->status !== 'pending_review') {
                throw new \DomainException('Only paid, accepted entries can be approved.');
            }
            if (! $approve && in_array($entry->status, ['approved', 'rejected', 'withdrawn'], true)) {
                throw new \DomainException('This entry cannot be rejected.');
            }
            $before = $entry->toArray();
            $entry->update(['status' => $approve ? 'approved' : 'rejected', 'rejection_reason' => $reason, 'reviewed_by' => $actorId, 'reviewed_at' => now()]);
            if (! $approve) {
                $tournament = $entry->event->tournament;
                foreach (array_filter([$entry->player_id, $entry->partner_id]) as $playerId) {
                    $payment = TournamentPayment::where('tournament_id', $tournament->id)
                        ->where('tournament_event_id', $tournament->fee_model === 'per_event' ? $entry->tournament_event_id : null)
                        ->where('player_id', $playerId)->where('status', 'completed')->first();
                    if (! $payment) {
                        continue;
                    }
                    $otherActive = $tournament->fee_model === 'per_tournament' && EventEntry::whereHas('event', fn ($q) => $q->where('tournament_id', $tournament->id))
                        ->whereKeyNot($entry->id)->whereIn('status', ['awaiting_partner', 'payment_due', 'pending_review', 'approved'])
                        ->where(fn ($q) => $q->where('player_id', $playerId)->orWhere('partner_id', $playerId))->exists();
                    if (! $otherActive) {
                        $payment->update(['refund_review_required' => true]);
                    }
                }
                $this->promoteWaitlist($entry->event);
            }
            $this->audit($entry->event->tournament, $actorId, $approve ? 'entry.approved' : 'entry.rejected', $before, $entry->toArray(), $reason);

            return $entry->fresh();
        });
    }

    public function promoteWaitlist(TournamentEvent $event): void
    {
        if ($event->capacity === null) {
            return;
        }
        $active = $event->entries()->whereIn('status', ['awaiting_partner', 'payment_due', 'pending_review', 'approved'])->count();
        if ($active >= $event->capacity) {
            return;
        }
        $next = $event->entries()->where('status', 'waitlisted')->oldest()->first();
        if ($next) {
            $next->update(['status' => $next->partner_id && ! $next->partner_accepted_at ? 'awaiting_partner' : 'payment_due', 'offered_at' => now()]);
            $this->refreshPaymentState($next);
        }
    }

    private function assertEligible(Player $player, TournamentEvent $event, Tournament $tournament): void
    {
        if ($player->status !== 'active' || ! $player->verified_at || ! $player->date_of_birth) {
            throw new \DomainException('Every entrant needs an active, verified profile with a birth date.');
        }
        if (! $player->memberships()->where('status', MembershipStatus::Approved->value)->exists()) {
            throw new \DomainException('Every entrant must belong to an approved club before entering a tournament.');
        }
        $age = $player->date_of_birth->diffInYears($tournament->start_date);
        if (($event->minimum_age !== null && $age < $event->minimum_age) || ($event->maximum_age_exclusive !== null && $age >= $event->maximum_age_exclusive)) {
            throw new \DomainException('A player does not meet this event’s age rule.');
        }
        if ($event->gender_rule !== 'open' && $event->gender_rule !== 'mixed' && $player->gender !== ($event->gender_rule === 'men' ? 'male' : 'female')) {
            throw new \DomainException('A player does not meet this event’s gender rule.');
        }
    }

    private function audit(Tournament $tournament, ?int $actorId, string $action, ?array $before, ?array $after, ?string $reason = null): void
    {
        app(AuditTrail::class)->tournament($tournament->id, $actorId, $action, $before, $after, $reason);
    }
}
