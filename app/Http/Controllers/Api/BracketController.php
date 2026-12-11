<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bracket;
use App\Models\BracketMatch;
use App\Models\TournamentEvent;
use App\Services\AuditTrail;
use App\Services\BracketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BracketController extends Controller
{
    public function __construct(private readonly BracketService $draws) {}

    public function show(TournamentEvent $event): JsonResponse
    {
        abort_unless(in_array($event->tournament->status, ['published', 'completed'], true), 404);
        $bracket = Bracket::with('matches')->where('tournament_event_id', $event->id)->where('status', 'published')->first();

        return $this->ok($bracket ? $this->view($bracket) : null);
    }

    public function manageShow(TournamentEvent $event): JsonResponse
    {
        Gate::authorize('generateDraw', $event->tournament);
        $bracket = Bracket::with('matches')->where('tournament_event_id', $event->id)->first();

        return $this->ok($bracket ? $this->view($bracket) : null);
    }

    public function generate(Request $request, TournamentEvent $event): JsonResponse
    {
        Gate::authorize('generateDraw', $event->tournament);
        $data = $request->validate(['seeding' => ['required', Rule::in(['manual', 'random'])]]);
        try {
            return $this->created($this->view($this->draws->generate($event, $data['seeding'])));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function publish(Bracket $bracket): JsonResponse
    {
        Gate::authorize('generateDraw', $bracket->event->tournament);
        DB::transaction(function () use ($bracket) {
            $bracket->update(['status' => 'published']);
            app(AuditTrail::class)->record('bracket.published', 'bracket', $bracket->id, $bracket->event->name.' draw published');
        });

        return $this->ok($this->view($bracket->load('matches')));
    }

    public function seedKnockout(Bracket $bracket): JsonResponse
    {
        Gate::authorize('generateDraw', $bracket->event->tournament);
        try {
            return $this->ok($this->view($this->draws->seedKnockout($bracket)));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function reseed(Request $request, Bracket $bracket): JsonResponse
    {
        Gate::authorize('generateDraw', $bracket->event->tournament);
        $data = $request->validate(['seeding' => ['required', Rule::in(['manual', 'random'])]]);
        try {
            return $this->ok($this->view($this->draws->reseed($bracket, $data['seeding'])));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function result(Request $request, BracketMatch $match): JsonResponse
    {
        Gate::authorize('recordResult', $match->bracket->event->tournament);
        $data = $request->validate(['winner_entry_id' => ['required', 'integer'], 'score' => ['required', 'string', 'max:100'], 'outcome' => ['required', Rule::in(['played', 'walkover', 'retirement'])]]);
        try {
            return $this->ok($this->view($this->draws->record($match, $data['winner_entry_id'], $data['score'], $data['outcome'], $request->user()->id)));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function correct(Request $request, BracketMatch $match): JsonResponse
    {
        Gate::authorize('recordResult', $match->bracket->event->tournament);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        try {
            return $this->ok($this->view($this->draws->correct($match, $request->user()->id, $data['reason'])));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function correctionImpact(BracketMatch $match): JsonResponse
    {
        Gate::authorize('recordResult', $match->bracket->event->tournament);

        return $this->ok($this->draws->correctionImpact($match));
    }

    private function view(Bracket $bracket): array
    {
        $bracket->loadMissing('matches', 'event.entries.player', 'event.entries.partner');
        $entrants = $bracket->event->entries->where('status', 'approved')->map(fn ($entry) => [
            'id' => $entry->id, 'name' => $entry->player->name.($entry->partner ? ' / '.$entry->partner->name : ''),
        ])->values()->all();

        return ['bracket' => $bracket->only(['id', 'tournament_event_id', 'format', 'status', 'knockout_seeded']),
            'entrants' => $entrants, 'matches' => $bracket->matches->toArray(), 'standings' => $this->draws->standings($bracket)];
    }
}
