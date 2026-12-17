<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportClubsRequest;
use App\Http\Requests\ListClubsRequest;
use App\Http\Requests\RegisterExistingClubRequest;
use App\Http\Requests\UpdateClubRequest;
use App\Http\Resources\ClubResource;
use App\Models\Club;
use App\Models\ClubOfficial;
use App\Services\ClubImportService;
use App\Services\ClubService;
use App\Services\FileStorageService;
use App\Support\NigerianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M3 — Clubs. Club registration itself goes through POST /auth/register
 * (type=club) so the account and club are created together.
 */
class ClubController extends Controller
{
    public function __construct(
        private readonly ClubService $clubService,
        private readonly ClubImportService $clubImport,
    ) {}

    /** GET /clubs — Super Admin / Secretary / Coordinator listing (search, status, paginated). */
    public function index(ListClubsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Club::class);

        $clubs = $this->clubService->list($request->validated(), $request->user());

        return $this->paginated($clubs, ClubResource::collection($clubs->items()));
    }

    /** GET /clubs/summary — KPI tiles, honoring the same filters as index(). */
    public function summary(ListClubsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Club::class);

        return $this->ok($this->clubService->summary($request->validated(), $request->user()));
    }

    /** GET /clubs/export — the same filtered rows as index(), as a CSV download. */
    public function export(ListClubsRequest $request): StreamedResponse
    {
        Gate::authorize('viewAny', Club::class);

        $rows = $this->clubService->exportRows($request->validated(), $request->user());

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Club', 'Club code', 'State', 'Chairman', 'Members', 'Registered', 'Status', 'Existing club']);

            foreach ($rows as $club) {
                fputcsv($handle, [
                    $club->name,
                    $club->club_code,
                    $club->state,
                    $club->chairman_name,
                    $club->members_count,
                    $club->registration_date?->toDateString(),
                    $club->status->value,
                    $club->is_existing ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, 'clubs-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * POST /clubs/import — a club-only file (name, state, address,
     * chairman_name). A matching name updates that club; an unmatched name
     * creates a new pending, unclaimed one — no new-club confirmation
     * needed here, since every row IS deliberately a club.
     */
    public function import(ImportClubsRequest $request): JsonResponse
    {
        Gate::authorize('import', Club::class);

        $report = $this->clubImport->importFromFile($request->file('file')->getRealPath());

        return $this->ok($report, 'Import complete.');
    }

    /** GET /clubs/{club} */
    public function show(Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        return $this->ok(new ClubResource($club->load('officials')->loadCount('memberships as members_count')));
    }

    /** PATCH /clubs/{club} (or POST with _method=PATCH when uploading files) */
    public function update(UpdateClubRequest $request, Club $club): JsonResponse
    {
        Gate::authorize('update', $club);

        return $this->ok(new ClubResource($this->clubService->update($club, $request->validated())), 'Club updated.');
    }

    /**
     * PATCH /clubs/{club}/state — an imported club confirming its state on
     * first login. Authorized via the plain `view` check (any owner), not
     * `update`'s good-standing gate — see ClubService::completeProfile().
     */
    public function updateState(Request $request, Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        $data = $request->validate(['state' => ['required', Rule::in(NigerianStates::ALL)]]);

        return $this->ok(new ClubResource($this->clubService->completeProfile($club, $data['state'])), 'Club updated.');
    }

    /** POST /clubs/{club}/approve — also reinstates a suspended club. */
    public function approve(Club $club): JsonResponse
    {
        Gate::authorize('changeStatus', $club);

        return $this->ok(new ClubResource($this->clubService->approve($club)), 'Club approved.');
    }

    /** POST /clubs/{club}/suspend */
    public function suspend(Club $club): JsonResponse
    {
        Gate::authorize('changeStatus', $club);

        return $this->ok(new ClubResource($this->clubService->suspend($club)), 'Club suspended.');
    }

    /** DELETE /clubs/{club} — Super Admin only. */
    public function destroy(Club $club): JsonResponse
    {
        Gate::authorize('delete', $club);

        $this->clubService->delete($club);

        return $this->ok(null, 'Club deleted.');
    }

    /**
     * POST /clubs/{club}/register-existing — an admin filling in a
     * paper-registry club's details and creating its login on its behalf.
     */
    public function registerExisting(RegisterExistingClubRequest $request, Club $club): JsonResponse
    {
        try {
            return $this->created(new ClubResource($this->clubService->registerExisting($club, $request->validated())), 'Club registered.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * GET /clubs/{club}/media/{slot}/base64 — a private club document as a
     * base64 data URL (same pattern as artisan-api's mediaAsDataUrl).
     * Slots: `cac` (CAC certificate).
     */
    public function mediaAsDataUrl(Club $club, string $slot): JsonResponse
    {
        Gate::authorize('view', $club);

        $path = match ($slot) {
            'cac' => $club->cac_document_path,
        };

        return $this->dataUrlResponse($path);
    }

    /**
     * GET /clubs/{club}/officials/{official}/media/id-document/base64 — an
     * official's ID document as a base64 data URL.
     */
    public function officialIdDocument(Club $club, ClubOfficial $official): JsonResponse
    {
        Gate::authorize('view', $club);

        return $this->dataUrlResponse($official->id_document_path);
    }

    /** GET /clubs/{club}/stats — dashboard stat tiles. */
    public function stats(Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        return $this->ok($this->clubService->stats($club));
    }

    /** GET /clubs/{club}/report — a club's own report (roster, standing, revenue by month). */
    public function report(Club $club): JsonResponse
    {
        Gate::authorize('view', $club);

        return $this->ok($this->clubService->report($club));
    }

    private function dataUrlResponse(?string $path): JsonResponse
    {
        $dataUrl = app(FileStorageService::class)->privateDataUrl($path);

        if ($dataUrl === null) {
            throw ValidationException::withMessages([
                'slot' => ['The requested file is not available for this club.'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $dataUrl,
        ]);
    }
}
