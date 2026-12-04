<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Shared response envelope for every ABCIN API endpoint — matches the
 * Century Laravel conventions skill: {success, message, data?, meta?}.
 * Controllers build this inline per the skill's pattern (not exclusively
 * through this trait) — these helpers exist for the handful of simple
 * lookup/404 cases that don't go through a Service.
 */
trait ApiResponse
{
    protected function ok(JsonResource|ResourceCollection|array|null $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Paginated list: `data` is the page of items, `meta` the page info.
     * Pass the page as a resource collection, e.g.
     * `$this->paginated($page, ClubResource::collection($page->items()))`,
     * so the API docs (Scramble) can infer the item shape.
     */
    protected function paginated(LengthAwarePaginator $paginator, ResourceCollection $items, string $message = 'OK'): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    protected function created(JsonResource|array|null $data = null, string $message = 'Created'): JsonResponse
    {
        return $this->ok($data, $message, 201);
    }

    protected function error(string $message, int $status = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }

    protected function notFound(string $message = 'Not found'): JsonResponse
    {
        return $this->error($message, 404);
    }
}
