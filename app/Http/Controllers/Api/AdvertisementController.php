<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AdPlacement;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdvertisementRequest;
use App\Http\Requests\UpdateAdvertisementRequest;
use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Paid adverts: GET /advertisements is public and returns only what is live
 * right now, grouped by placement; admin/advertisements/* is the full
 * management API, gated by AdvertisementPolicy::manage.
 */
class AdvertisementController extends Controller
{
    public function __construct(private readonly AdvertisementService $advertisements) {}

    /** GET /advertisements — public, live adverts grouped by placement. */
    public function index(): JsonResponse
    {
        return $this->ok($this->advertisements->livePlacements());
    }

    /** GET /admin/advertisements/placements — the sizes and limits the admin form shows. */
    public function placements(): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        return $this->ok(AdPlacement::specification());
    }

    /** GET /admin/advertisements?placement=&status=&search=&page= */
    public function adminIndex(Request $request): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        $request->validate([
            'placement' => ['nullable', 'in:'.implode(',', AdPlacement::values())],
            'status' => ['nullable', 'in:'.implode(',', Advertisement::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $adverts = $this->advertisements->list([
            'placement' => $request->query('placement'),
            'status' => $request->query('status'),
            'search' => $request->query('search'),
            'per_page' => min($request->integer('per_page', 20), 100),
        ]);

        return $this->paginated($adverts, AdvertisementResource::collection($adverts->items()));
    }

    /** POST /admin/advertisements (multipart) */
    public function store(StoreAdvertisementRequest $request): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        return $this->created(
            new AdvertisementResource($this->advertisements->create($request->validated())),
            'Advert created.',
        );
    }

    /** POST /admin/advertisements/{advertisement} with _method=PATCH when replacing files */
    public function update(UpdateAdvertisementRequest $request, Advertisement $advertisement): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        return $this->ok(
            new AdvertisementResource($this->advertisements->update($advertisement, $request->validated())),
            'Advert updated.',
        );
    }

    /** DELETE /admin/advertisements/{advertisement} */
    public function destroy(Advertisement $advertisement): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        $this->advertisements->delete($advertisement);

        return $this->ok(null, 'Advert deleted.');
    }

    /** POST /admin/advertisements/{advertisement}/pause */
    public function pause(Advertisement $advertisement): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        return $this->ok(new AdvertisementResource($this->advertisements->pause($advertisement)), 'Advert paused.');
    }

    /** POST /admin/advertisements/{advertisement}/resume */
    public function resume(Advertisement $advertisement): JsonResponse
    {
        Gate::authorize('manage', Advertisement::class);

        return $this->ok(new AdvertisementResource($this->advertisements->resume($advertisement)), 'Advert resumed.');
    }
}
