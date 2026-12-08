<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransferWindowRequest;
use App\Http\Resources\TransferWindowResource;
use App\Models\TransferWindow;
use App\Services\TransferWindowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Super Admin manages transfer windows; any authenticated user can read
 * the current/next window to show a banner on their own dashboard.
 */
class TransferWindowController extends Controller
{
    public function __construct(private readonly TransferWindowService $transferWindows) {}

    /** GET /transfer-windows */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TransferWindow::class);

        $windows = $this->transferWindows->list(['per_page' => $request->integer('per_page', 15)]);

        return $this->paginated($windows, TransferWindowResource::collection($windows->items()));
    }

    /** GET /transfer-windows/current — the open window, or the next scheduled one, for a dashboard banner. */
    public function current(): JsonResponse
    {
        Gate::authorize('viewAny', TransferWindow::class);

        $current = $this->transferWindows->current();
        $next = $current ? null : $this->transferWindows->next();

        return $this->ok([
            'is_open' => $current !== null,
            'current' => $current ? new TransferWindowResource($current) : null,
            'next' => $next ? new TransferWindowResource($next) : null,
        ]);
    }

    /** POST /transfer-windows */
    public function store(StoreTransferWindowRequest $request): JsonResponse
    {
        Gate::authorize('manage', TransferWindow::class);

        $window = $this->transferWindows->create($request->validated(), $request->user());

        return $this->created(new TransferWindowResource($window), 'Transfer window created.');
    }

    /** DELETE /transfer-windows/{transferWindow} */
    public function destroy(TransferWindow $transferWindow): JsonResponse
    {
        Gate::authorize('manage', TransferWindow::class);

        $this->transferWindows->delete($transferWindow);

        return $this->ok(null, 'Transfer window deleted.');
    }
}
