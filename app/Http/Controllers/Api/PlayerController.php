<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\MembershipType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportPlayersRequest;
use App\Http\Requests\ListPlayersRequest;
use App\Http\Requests\RequestMembershipRequest;
use App\Http\Requests\UpdatePlayerAccountRequest;
use App\Http\Requests\UpdatePlayerRequest;
use App\Http\Resources\MemberResource;
use App\Http\Resources\PlayerResource;
use App\Models\Club;
use App\Models\Player;
use App\Services\PlayerImportService;
use App\Services\PlayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M4 — Players. Player self-registration goes through POST /auth/register
 * (type=player), same as a club does — see PlayerService::createForUser().
 */
class PlayerController extends Controller
{
    public function __construct(
        private readonly PlayerService $playerService,
        private readonly PlayerImportService $playerImport,
    ) {}

    /** GET /players — Super Admin / Secretary / Coordinator listing (search, status, category, club, paginated). */
    public function index(ListPlayersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Player::class);

        $players = $this->playerService->list($request->validated(), $request->user());

        return $this->paginated($players, PlayerResource::collection($players->items()));
    }

    /** GET /players/summary — KPI tiles, honoring the same filters as index(). */
    public function summary(ListPlayersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Player::class);

        return $this->ok($this->playerService->summary($request->validated(), $request->user()));
    }

    /** GET /players/export — the same filtered rows as index(), as a CSV download. */
    public function export(ListPlayersRequest $request): StreamedResponse
    {
        Gate::authorize('viewAny', Player::class);

        $rows = $this->playerService->exportRows($request->validated(), $request->user());

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Player', 'Player ID', 'Category', 'Email', 'Phone', 'Club(s)', 'Status']);

            foreach ($rows as $player) {
                fputcsv($handle, [
                    $player->name,
                    $player->player_code,
                    $player->category?->value,
                    $player->email,
                    $player->phone,
                    $player->memberships->pluck('club.name')->filter()->implode(', '),
                    $player->status,
                ]);
            }

            fclose($handle);
        }, 'players-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** GET /players/{player} */
    public function show(Player $player): JsonResponse
    {
        Gate::authorize('view', $player);

        return $this->ok(new PlayerResource($player->load('memberships.club', 'user')));
    }

    /** PATCH /players/{player} — profile fields only, never status or player_code. */
    public function update(UpdatePlayerRequest $request, Player $player): JsonResponse
    {
        Gate::authorize('update', $player);

        return $this->ok(new PlayerResource($this->playerService->update($player, $request->validated())), 'Player updated.');
    }

    /** PATCH /players/{player}/account — Super Admin editing the linked login (email/phone/password). */
    public function updateAccount(UpdatePlayerAccountRequest $request, Player $player): JsonResponse
    {
        $updated = $this->playerService->updateAccount($player, $request->validated());

        return $this->ok(new PlayerResource($updated->load('user')), 'Account updated.');
    }

    /** POST /players/{player}/verify — confirms identity (requires a NIN), flips status to active, mints the player code. */
    public function verify(Player $player, Request $request): JsonResponse
    {
        Gate::authorize('verify', $player);

        try {
            return $this->ok(new PlayerResource($this->playerService->verify($player, $request->user())), 'Player verified.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }
    }

    /** POST /players/{player}/suspend */
    public function suspend(Player $player): JsonResponse
    {
        Gate::authorize('changeStatus', $player);

        return $this->ok(new PlayerResource($this->playerService->suspend($player)), 'Player suspended.');
    }

    /**
     * POST /players/import/preview — dry run over the same file, reporting
     * which PRIMARY CLUB / SECONDARY CLUB names already match an existing
     * club and which would be new. Drives the combined-import confirmation
     * dialog before anything is written.
     */
    public function previewImport(ImportPlayersRequest $request): JsonResponse
    {
        Gate::authorize('import', Player::class);

        $preview = $this->playerImport->previewFromFile($request->file('file')->getRealPath());

        return $this->ok($preview);
    }

    /**
     * POST /players/import — an admin bulk-uploading any club's roster,
     * using the sheet's own PRIMARY CLUB / SECONDARY CLUB columns.
     * mode=combined (default) can create a new pending, unclaimed club for
     * an unmatched name, except any name in exclude_clubs (from the
     * preview-confirmation step); mode=player never creates a club — an
     * unmatched name just skips that membership.
     */
    public function import(ImportPlayersRequest $request): JsonResponse
    {
        Gate::authorize('import', Player::class);

        $report = $this->playerImport->importFromFile(
            $request->file('file')->getRealPath(),
            onlyClub: null,
            excludedClubNames: $request->validated('exclude_clubs') ?? [],
            allowNewClubs: ($request->validated('mode') ?? 'combined') !== 'player',
        );

        return $this->ok($report, 'Import complete.');
    }

    /** POST /players/{player}/memberships — the player asking to join a club. */
    public function requestMembership(RequestMembershipRequest $request, Player $player): JsonResponse
    {
        Gate::authorize('update', $player);

        $club = Club::findOrFail($request->validated('club_id'));
        $type = MembershipType::from($request->validated('type') ?? MembershipType::Primary->value);

        try {
            return $this->created(new MemberResource($this->playerService->requestMembership($player, $club, $type)), 'Membership requested.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
