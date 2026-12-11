<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicPlayerProfileResource;
use App\Http\Resources\PublicPlayerResource;
use App\Services\PublicPlayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public, logged-out-visible players directory. Verified (active) players
 * only; see PublicPlayerResource and PublicPlayerProfileResource for
 * exactly what's exposed.
 */
class PublicPlayerController extends Controller
{
    public function __construct(private readonly PublicPlayerService $players) {}

    /** GET /public/players?search=&category=&club=&zone=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $players = $this->players->publicList([
            'search' => $request->query('search'),
            'category' => $request->query('category'),
            'club' => $request->query('club'),
            'zone' => $request->query('zone'),
            'per_page' => $request->integer('per_page', 24),
        ]);

        return $this->paginated($players, PublicPlayerResource::collection($players->items()));
    }

    /** GET /public/players/{player_code} */
    public function show(string $playerCode): JsonResponse
    {
        return $this->ok(new PublicPlayerProfileResource($this->players->publicShow($playerCode)));
    }
}
