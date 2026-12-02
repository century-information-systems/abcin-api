<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Shared response envelope for every ABCIN API endpoint — see "API response
 * conventions" in Module 0 of the Technical Build Plan.
 *
 * Success: { "data": ..., "message": ... }
 * Validation errors (422) and generic errors already follow this shape via
 * Laravel's default exception handling — see bootstrap/app.php.
 */
trait ApiResponse
{
    protected function ok(JsonResource|ResourceCollection|array|null $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    protected function created(JsonResource|array|null $data = null, string $message = 'Created'): JsonResponse
    {
        return $this->ok($data, $message, 201);
    }

    protected function error(string $message, int $status = 400, array $errors = []): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $message,
            'errors' => $errors ?: null,
        ]), $status);
    }

    protected function notFound(string $message = 'Not found'): JsonResponse
    {
        return $this->error($message, 404);
    }
}
