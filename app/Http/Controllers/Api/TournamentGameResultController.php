<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\EventEntry;
use App\Models\GameResult;
use App\Models\Membership;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Models\TournamentEvent;
use App\Support\TournamentEventCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TournamentGameResultController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);

        $rows = GameResult::query()->latest('played_on')->get()->map(function (GameResult $result) {
            $row = $result->toArray();
            $event = $result->tournament_event_id ? TournamentEvent::with('tournament')->find($result->tournament_event_id) : null;
            $row['tournament_id'] = $event?->tournament_id;
            $row['tournament_name'] = $event?->tournament?->name;
            $row['event_name'] = $event?->name ?? $result->category;
            $row['side_a_clubs'] = [];
            $row['side_b_clubs'] = [];
            if ($result->bracket_match_id) {
                foreach (['side_a', 'side_b'] as $side) {
                    $entries = EventEntry::with(['player', 'partner'])->whereIn('id', $result->$side)->get();
                    $row[$side] = $entries->map(fn (EventEntry $entry) => $entry->player->name.($entry->partner ? ' / '.$entry->partner->name : ''))->all();
                    $row[$side.'_clubs'] = $entries->flatMap(fn (EventEntry $entry) => array_filter([$entry->player_id, $entry->partner_id]))
                        ->unique()->map(fn (int $id) => Membership::with('club')->where('player_id', $id)
                            ->where('type', MembershipType::Primary->value)->where('status', MembershipStatus::Approved->value)
                            ->first()?->club?->name ?? '—')->values()->all();
                }
            }

            return $row;
        });

        return $this->ok($rows->all());
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_column(TournamentEventCatalog::all(), 'name'))],
            'side_a' => ['required', 'array', 'min:1', 'max:2'], 'side_a.*' => ['required', 'string', 'max:255'],
            'side_b' => ['required', 'array', 'min:1', 'max:2'], 'side_b.*' => ['required', 'string', 'max:255'],
            'winner' => ['required', Rule::in(['a', 'b'])], 'score' => ['required', 'string', 'max:100'],
            'played_on' => ['required', 'date', 'before_or_equal:today'],
            'tournament_event_id' => ['nullable', 'exists:tournament_events,id'],
        ]);
        $data['outcome'] = 'played';
        $data['recorded_by'] = $request->user()->id;

        return $this->created(GameResult::create($data)->toArray());
    }
}
