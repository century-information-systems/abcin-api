<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bracket;
use App\Models\EventEntry;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentPayment;
use App\Rules\NigerianPhone;
use App\Services\AuditTrail;
use App\Services\FileStorageService;
use App\Services\TournamentService;
use App\Support\NigerianStates;
use App\Support\TournamentEventCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TournamentController extends Controller
{
    public function __construct(private readonly TournamentService $service) {}

    public function catalog(): JsonResponse
    {
        return $this->ok(TournamentEventCatalog::all());
    }

    public function index(): JsonResponse
    {
        return $this->ok(Tournament::with(['events', 'winners'])->whereIn('status', ['published', 'completed'])->orderBy('start_date')->get()->toArray());
    }

    public function show(string $identifier): JsonResponse
    {
        $tournament = Tournament::with(['events', 'winners'])->where('slug', $identifier)->orWhere('id', $identifier)->firstOrFail();
        abort_unless(in_array($tournament->status, ['published', 'completed'], true), 404);

        return $this->ok($tournament->toArray());
    }

    public function manageIndex(): JsonResponse
    {
        Gate::authorize('viewAny', Tournament::class);

        return $this->ok(Tournament::with(['events', 'winners'])->latest()->get()->toArray());
    }

    public function manageShow(Tournament $tournament): JsonResponse
    {
        Gate::authorize('view', $tournament);

        return $this->ok($tournament->load(['events', 'winners'])->toArray());
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Tournament::class);

        try {
            return $this->created($this->service->save($this->validated($request), $request->user()->id)->toArray());
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function update(Request $request, Tournament $tournament): JsonResponse
    {
        Gate::authorize('update', $tournament);
        try {
            return $this->ok($this->service->save($this->validated($request), $request->user()->id, $tournament)->toArray());
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function publish(Request $request, Tournament $tournament): JsonResponse
    {
        Gate::authorize('publish', $tournament);
        if ($tournament->status !== 'draft') {
            return $this->error('Only a draft tournament can be published.', 422);
        }
        if (! $tournament->events()->exists()) {
            return $this->error('Add at least one event before publishing.', 422);
        }
        DB::transaction(function () use ($tournament, $request) {
            $tournament->update(['status' => 'published']);
            $this->auditAction($tournament, 'tournament.published', $request->user()->id);
        });

        return $this->ok($tournament->load(['events', 'winners'])->toArray());
    }

    public function closeRegistration(Request $request, Tournament $tournament): JsonResponse
    {
        Gate::authorize('update', $tournament);
        if ($tournament->status !== 'published') {
            return $this->error('Publish the tournament before closing registration.', 422);
        }
        if ($tournament->registration_closed_at) {
            return $this->error('Registration is already closed.', 422);
        }
        DB::transaction(function () use ($tournament, $request) {
            $tournament->update(['registration_closed_at' => now()]);
            $this->auditAction($tournament, 'registration.closed', $request->user()->id);
        });

        return $this->ok($tournament->load(['events', 'winners'])->toArray());
    }

    public function complete(Request $request, Tournament $tournament): JsonResponse
    {
        Gate::authorize('update', $tournament);

        // A tournament nobody entered through this system is one being
        // recorded after the fact — a past championship going into the
        // archive. There is no registration to close and no draw to finish,
        // so the checks below would make it impossible to complete and
        // therefore impossible to attach its winners to. Everything that did
        // run here is still held to the full bar.
        $hasEntries = $tournament->events()->whereHas('entries')->exists();

        if ($hasEntries) {
            if ($tournament->status !== 'published' || ! $tournament->registration_closed_at) {
                return $this->error('Close registration before completing the tournament.', 422);
            }
            foreach ($tournament->events as $event) {
                $bracket = Bracket::where('tournament_event_id', $event->id)->first();
                if (! $bracket || $bracket->status !== 'published' || $bracket->matches()->whereNull('winner_entry_id')->exists()) {
                    return $this->error('Publish and finish every event draw first.', 422);
                }
            }
        } elseif ($tournament->status === 'draft') {
            return $this->error('Publish the tournament before completing it.', 422);
        }
        DB::transaction(function () use ($tournament, $request) {
            $tournament->update(['status' => 'completed']);
            $this->auditAction($tournament, 'tournament.completed', $request->user()->id);
        });

        return $this->ok($tournament->load(['events', 'winners'])->toArray());
    }

    public function audit(Tournament $tournament): JsonResponse
    {
        Gate::authorize('view', $tournament);

        return $this->ok(DB::table('tournament_audit_logs')->where('tournament_id', $tournament->id)->orderByDesc('id')->limit(100)->get()->toArray());
    }

    public function upload(Request $request, Tournament $tournament, FileStorageService $files): JsonResponse
    {
        Gate::authorize('update', $tournament);
        $data = $request->validate(['banner' => ['nullable', 'image', 'max:4096'], 'rules' => ['nullable', 'file', 'mimes:pdf', 'max:10240']]);
        if (isset($data['banner'])) {
            $files->deletePublic($tournament->banner_path);
            $tournament->banner_path = $files->storePublic($data['banner'], "tournaments/{$tournament->id}");
        }
        if (isset($data['rules'])) {
            $files->deletePublic($tournament->rules_path);
            $tournament->rules_path = $files->storePublic($data['rules'], "tournaments/{$tournament->id}");
        }
        $tournament->save();

        return $this->ok($tournament->load(['events', 'winners'])->toArray());
    }

    public function enter(Request $request, TournamentEvent $event): JsonResponse
    {
        Gate::authorize('enter', $event->tournament);
        $data = $request->validate(['partner_id' => ['nullable', 'integer', 'exists:players,id']]);
        try {
            $entry = $this->service->enter($event, $request->user()->player, isset($data['partner_id']) ? Player::findOrFail($data['partner_id']) : null);

            return $this->created($entry->toArray());
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function myEntries(Request $request): JsonResponse
    {
        Gate::authorize('enter', Tournament::class);
        $id = $request->user()->player?->id;

        $entries = EventEntry::with(['event.tournament', 'player', 'partner'])
            ->where('player_id', $id)->orWhere('partner_id', $id)->latest()->get();

        return $this->ok($entries->map(function (EventEntry $entry) use ($id) {
            $data = $entry->toArray();
            $tournament = $entry->event->tournament;
            $data['my_payment_status'] = $tournament->fee_model === 'free' ? null : TournamentPayment::where('tournament_id', $tournament->id)
                ->where('tournament_event_id', $tournament->fee_model === 'per_event' ? $entry->tournament_event_id : null)
                ->where('player_id', $id)->value('status');

            return $data;
        })->all());
    }

    public function players(Request $request): JsonResponse
    {
        Gate::authorize('enter', Tournament::class);
        $search = trim((string) $request->query('search', ''));
        if (mb_strlen($search) < 2) {
            return $this->ok([]);
        }

        return $this->ok(Player::query()->where('status', 'active')->whereNotNull('verified_at')
            ->where('name', 'like', '%'.addcslashes($search, '%_').'%')->whereKeyNot($request->user()->player->id)
            ->limit(10)->get(['id', 'name', 'player_code'])->toArray());
    }

    public function withdraw(Request $request, EventEntry $entry): JsonResponse
    {
        Gate::authorize('enter', Tournament::class);
        $playerId = $request->user()->player?->id;
        abort_unless(in_array($playerId, [$entry->player_id, $entry->partner_id], true), 403);
        if ($entry->status === 'approved' || $entry->event->tournament->start_date->isPast()) {
            return $this->error('Ask an admin to withdraw an approved or started entry.', 422);
        }
        $entry->update(['status' => 'withdrawn']);
        $this->service->promoteWaitlist($entry->event);

        return $this->ok($entry->toArray());
    }

    public function accept(Request $request, EventEntry $entry): JsonResponse
    {
        Gate::authorize('enter', Tournament::class);
        try {
            return $this->ok($this->service->accept($entry, $request->user()->player)->toArray());
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function entries(Tournament $tournament): JsonResponse
    {
        Gate::authorize('reviewEntries', $tournament);

        $entries = EventEntry::with(['event', 'player.memberships.club', 'partner.memberships.club'])
            ->whereHas('event', fn ($q) => $q->where('tournament_id', $tournament->id))
            ->latest()->get();

        return $this->ok($entries->map(fn (EventEntry $entry) => [
            ...$entry->attributesToArray(),
            'event' => $entry->event?->toArray(),
            'player' => $this->entrant($entry->player),
            'partner' => $this->entrant($entry->partner),
        ])->all());
    }

    /** The entrant fields the admin entries table shows: who they are and which club they play for, never their NIN. */
    private function entrant(?Player $player): ?array
    {
        if (! $player) {
            return null;
        }

        $club = $player->primaryClub();

        return [
            'id' => $player->id,
            'name' => $player->name,
            'player_code' => $player->player_code,
            'gender' => $player->gender,
            'category' => $player->category?->value,
            'club' => $club ? ['id' => $club->id, 'name' => $club->name, 'state' => $club->state] : null,
        ];
    }

    public function review(Request $request, EventEntry $entry): JsonResponse
    {
        Gate::authorize('reviewEntries', $entry->event->tournament);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:1000']]);
        try {
            return $this->ok($this->service->review($entry, $data['decision'] === 'approve', $request->user()->id, $data['reason'] ?? null)->toArray());
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    private function validated(Request $request): array
    {
        $catalog = array_keys(TournamentEventCatalog::all());

        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'scope' => ['sometimes', Rule::in(['local', 'international'])],
            'description' => ['nullable', 'string'],
            'organiser' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email'],
            'contact_phone' => ['nullable', 'string', new NigerianPhone],
            'venue' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', Rule::in(NigerianStates::ALL)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'registration_opens_at' => ['required', 'date', 'before:registration_closes_at'],
            'registration_closes_at' => ['required', 'date', 'before_or_equal:start_date'],
            'fee_model' => ['required', Rule::in(['free', 'per_tournament', 'per_event'])],
            'tournament_fee_kobo' => ['required_if:fee_model,per_tournament', 'integer', 'min:0'],
            'max_events_per_player' => ['nullable', 'integer', 'min:1'],
            'prize_pool_kobo' => ['nullable', 'integer', 'min:0'],
            'events' => ['sometimes', 'array'],
            'events.*.code' => ['required', Rule::in($catalog)],
            'events.*.format' => ['required', Rule::in(['single_elim', 'double_elim', 'round_robin'])],
            'events.*.capacity' => ['nullable', 'integer', 'min:2'],
            'events.*.fee_kobo' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function auditAction(Tournament $tournament, string $action, int $actorId): void
    {
        app(AuditTrail::class)->tournament($tournament->id, $actorId, $action, null, $tournament->toArray());
    }
}
