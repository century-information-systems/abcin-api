<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMatchResultRequest;
use App\Http\Requests\UpdateMatchResultRequest;
use App\Http\Resources\MatchResultResource;
use App\Models\MatchResult;
use App\Services\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * M9 — Technical/Super Admin record and correct match results; the public
 * rankings in RankingController are computed from these.
 */
class MatchResultController extends Controller
{
    public function __construct(private readonly RankingService $rankings) {}

    /** GET /match-results?player_id=&category=&page= */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', MatchResult::class);

        $matches = $this->rankings->listMatchResults([
            'player_id' => $request->query('player_id'),
            'category' => $request->query('category'),
            'per_page' => $request->integer('per_page', 15),
        ]);

        return $this->paginated($matches, MatchResultResource::collection($matches->items()));
    }

    /** POST /match-results */
    public function store(StoreMatchResultRequest $request): JsonResponse
    {
        Gate::authorize('manage', MatchResult::class);

        try {
            return $this->created(new MatchResultResource($this->rankings->recordMatch($request->validated(), $request->user())), 'Match result recorded.');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /** PATCH /match-results/{matchResult} */
    public function update(UpdateMatchResultRequest $request, MatchResult $matchResult): JsonResponse
    {
        Gate::authorize('manage', MatchResult::class);

        return $this->ok(new MatchResultResource($this->rankings->updateMatchResult($matchResult, $request->validated())), 'Match result updated.');
    }

    /** DELETE /match-results/{matchResult} */
    public function destroy(MatchResult $matchResult): JsonResponse
    {
        Gate::authorize('manage', MatchResult::class);

        $this->rankings->deleteMatchResult($matchResult);

        return $this->ok(null, 'Match result deleted.');
    }
}
