<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendCoordinatorMessageRequest;
use App\Http\Requests\StoreCoordinatorRequest;
use App\Http\Requests\UpdateCoordinatorRequest;
use App\Http\Resources\CoordinatorResource;
use App\Models\Coordinator;
use App\Services\ClubService;
use App\Services\CoordinatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * M6 — ABCIN's own zonal/state coordinator directory. Super Admin only
 * (see CoordinatorPolicy). A coordinator starts as a bio-only listing;
 * POST .../assign-login (added post-M11) turns it into a real, zone-scoped
 * login via CoordinatorService::assignLogin() — see App\Enums\Role::Coordinator.
 */
class CoordinatorController extends Controller
{
    public function __construct(
        private readonly CoordinatorService $coordinators,
        private readonly ClubService $clubService,
    ) {}

    /** GET /coordinators — optionally filtered by zone/state. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Coordinator::class);

        $coordinators = $this->coordinators->list([
            'zone' => $request->query('zone'),
            'state' => $request->query('state'),
            'per_page' => $request->integer('per_page', 15),
        ]);

        return $this->paginated($coordinators, CoordinatorResource::collection($coordinators->items()));
    }

    /** POST /coordinators */
    public function store(StoreCoordinatorRequest $request): JsonResponse
    {
        Gate::authorize('manage', Coordinator::class);

        return $this->created(new CoordinatorResource($this->coordinators->create($request->validated())), 'Coordinator added.');
    }

    /** PATCH /coordinators/{coordinator} */
    public function update(UpdateCoordinatorRequest $request, Coordinator $coordinator): JsonResponse
    {
        Gate::authorize('manage', Coordinator::class);

        return $this->ok(new CoordinatorResource($this->coordinators->update($coordinator, $request->validated())), 'Coordinator updated.');
    }

    /** DELETE /coordinators/{coordinator} */
    public function destroy(Coordinator $coordinator): JsonResponse
    {
        Gate::authorize('manage', Coordinator::class);

        $this->coordinators->delete($coordinator);

        return $this->ok(null, 'Coordinator deleted.');
    }

    /** POST /coordinators/{coordinator}/message */
    public function message(SendCoordinatorMessageRequest $request, Coordinator $coordinator): JsonResponse
    {
        Gate::authorize('manage', Coordinator::class);

        $this->coordinators->sendMessage($coordinator, $request->string('subject')->value(), $request->string('body')->value());

        return $this->ok(null, 'Message sent.');
    }

    /**
     * GET /coordinators/me/report — a Coordinator's own zonal report
     * (roster, standing, revenue across its zone's clubs). Self-scoped —
     * there's no {coordinator} to authorize against another user's record,
     * so this checks the role directly rather than going through
     * CoordinatorPolicy (which governs managing the directory, not this).
     */
    public function myReport(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasRole(Role::Coordinator->value) || ! $user->coordinator) {
            return $this->error('Only a coordinator account can view a zonal report.', 403);
        }

        return $this->ok($this->clubService->zoneReport($user->coordinator->zoneStates()));
    }

    /** POST /coordinators/{coordinator}/assign-login — turns a bio listing into a real, zone-scoped account. */
    public function assignLogin(Coordinator $coordinator): JsonResponse
    {
        Gate::authorize('manage', Coordinator::class);

        try {
            $result = $this->coordinators->assignLogin($coordinator);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->ok([
            'coordinator' => new CoordinatorResource($coordinator->fresh()),
            'temporary_password' => $result['temporary_password'],
        ], 'Login assigned.');
    }
}
