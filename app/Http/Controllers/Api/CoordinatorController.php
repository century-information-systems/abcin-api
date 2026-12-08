<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendCoordinatorMessageRequest;
use App\Http\Requests\StoreCoordinatorRequest;
use App\Http\Requests\UpdateCoordinatorRequest;
use App\Http\Resources\CoordinatorResource;
use App\Models\Coordinator;
use App\Services\CoordinatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * M6 — ABCIN's own zonal/state coordinator directory. Super Admin only
 * (see CoordinatorPolicy); there's no coordinator login account, so this
 * is purely an admin-maintained list with a one-off "message" action.
 */
class CoordinatorController extends Controller
{
    public function __construct(private readonly CoordinatorService $coordinators) {}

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
}
