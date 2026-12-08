<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderLeadersRequest;
use App\Http\Requests\StoreLeaderRequest;
use App\Http\Requests\UpdateLeaderRequest;
use App\Http\Resources\LeaderResource;
use App\Models\Leader;
use App\Services\LeaderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CR-13 — ABCIN's leadership page (Exco, Past Chairmen, Board of
 * Trustees). Public read endpoint is published-only and carries no
 * auth; admin/* endpoints are Content Manager's full CRUD, gated by
 * LeaderPolicy::manage.
 */
class LeaderController extends Controller
{
    public function __construct(private readonly LeaderService $leaders) {}

    /** GET /leaders?group= — public, published only. */
    public function index(Request $request): JsonResponse
    {
        $leaders = $this->leaders->listPublished(['group' => $request->query('group')]);

        return $this->ok(LeaderResource::collection($leaders));
    }

    /** GET /admin/leaders?group=&page= — Content Manager / Super Admin, every status. */
    public function adminIndex(Request $request): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        $leaders = $this->leaders->list([
            'group' => $request->query('group'),
            'per_page' => $request->integer('per_page', 20),
        ]);

        return $this->paginated($leaders, LeaderResource::collection($leaders->items()));
    }

    /** POST /admin/leaders */
    public function store(StoreLeaderRequest $request): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        return $this->created(new LeaderResource($this->leaders->create($request->validated())), 'Leader added.');
    }

    /** PATCH /admin/leaders/{leader} (or POST with _method=PATCH when uploading a photo) */
    public function update(UpdateLeaderRequest $request, Leader $leader): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        return $this->ok(new LeaderResource($this->leaders->update($leader, $request->validated())), 'Leader updated.');
    }

    /** DELETE /admin/leaders/{leader} */
    public function destroy(Leader $leader): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        $this->leaders->delete($leader);

        return $this->ok(null, 'Leader deleted.');
    }

    /** POST /admin/leaders/{leader}/publish */
    public function publish(Leader $leader): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        return $this->ok(new LeaderResource($this->leaders->publish($leader)), 'Leader published.');
    }

    /** POST /admin/leaders/{leader}/unpublish */
    public function unpublish(Leader $leader): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        return $this->ok(new LeaderResource($this->leaders->unpublish($leader)), 'Leader unpublished.');
    }

    /** PATCH /admin/leaders/reorder */
    public function reorder(ReorderLeadersRequest $request): JsonResponse
    {
        Gate::authorize('manage', Leader::class);

        $this->leaders->reorder($request->validated('ordered_ids'));

        return $this->ok(null, 'Order saved.');
    }
}
