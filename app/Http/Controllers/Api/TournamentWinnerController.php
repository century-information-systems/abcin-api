<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Concerns\UploadRules;
use App\Models\Tournament;
use App\Models\TournamentWinner;
use App\Services\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Champions attached to a tournament, for the results archive and the
 * landing-page showcase. Authorized off the parent tournament — recording who
 * won is part of managing it, so there is no separate policy.
 */
class TournamentWinnerController extends Controller
{
    public function __construct(private readonly FileStorageService $files) {}

    public function index(Tournament $tournament): JsonResponse
    {
        Gate::authorize('view', $tournament);

        return $this->ok($tournament->winners()->with('event')->get()->toArray());
    }

    public function store(Request $request, Tournament $tournament): JsonResponse
    {
        Gate::authorize('update', $tournament);

        $data = $this->validated($request, $tournament);

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $this->files->storePublic($request->file('photo'), "tournaments/{$tournament->id}/winners");
        }
        unset($data['photo']);

        $winner = $tournament->winners()->create($data);

        // refresh() so the response carries the columns the database filled
        // in (position defaults to 1) rather than nulls the client would
        // then have to guess about.
        return $this->created($winner->refresh()->load('event')->toArray());
    }

    public function update(Request $request, TournamentWinner $winner): JsonResponse
    {
        Gate::authorize('update', $winner->tournament);

        $data = $this->validated($request, $winner->tournament);

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $this->files->storePublic(
                $request->file('photo'),
                "tournaments/{$winner->tournament_id}/winners",
            );
        }
        unset($data['photo']);

        $winner->update($data);

        return $this->ok($winner->fresh()->load('event')->toArray());
    }

    public function destroy(TournamentWinner $winner): JsonResponse
    {
        Gate::authorize('update', $winner->tournament);

        $winner->delete();

        return $this->ok([], 'Winner removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Tournament $tournament): array
    {
        $partial = $request->isMethod('patch');

        $data = $request->validate([
            // Always required: it is what the public pages actually display,
            // and an international champion will have no ABCIN player row.
            'player_name' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'partner_name' => ['nullable', 'string', 'max:255'],
            'club_name' => ['nullable', 'string', 'max:255'],
            'player_id' => ['nullable', 'integer', Rule::exists('players', 'id')],
            // Scoped to this tournament's own events so a winner can't be
            // filed under someone else's event.
            'tournament_event_id' => [
                'nullable',
                'integer',
                Rule::exists('tournament_events', 'id')->where('tournament_id', $tournament->id),
            ],
            'position' => ['nullable', 'integer', 'min:1', 'max:8'],
            'note' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'photo' => ['nullable', ...UploadRules::image()],
        ]);

        // position and sort_order are NOT NULL with defaults — an omitted
        // field must fall through to the default, not overwrite it with null.
        foreach (['position', 'sort_order'] as $withDefault) {
            if (array_key_exists($withDefault, $data) && $data[$withDefault] === null) {
                unset($data[$withDefault]);
            }
        }

        return $data;
    }
}
