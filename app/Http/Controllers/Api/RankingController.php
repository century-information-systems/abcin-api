<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PlayerCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\RankingResource;
use App\Services\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M9 — public leaderboard, computed live from match_results. No auth, same
 * as news/gallery: anyone can look up the current rankings.
 */
class RankingController extends Controller
{
    public function __construct(private readonly RankingService $rankings) {}

    /** GET /rankings?category=active|veteran&page=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $category = PlayerCategory::tryFrom((string) $request->query('category', PlayerCategory::Active->value))
            ?? PlayerCategory::Active;

        $page = max(1, $request->integer('page', 1));
        $perPage = min(50, max(1, $request->integer('per_page', 15)));

        $result = $this->rankings->paginatedLeaderboard($category, $page, $perPage);

        // Hand-built, not $this->paginated(): the leaderboard is aggregated
        // in PHP (see RankingService::leaderboard), not an Eloquent
        // LengthAwarePaginator, so there's no paginator instance to hand
        // that helper — the envelope shape is still identical.
        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => RankingResource::collection($result['data']),
            'meta' => $result['meta'],
        ]);
    }
}
