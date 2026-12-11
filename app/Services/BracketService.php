<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bracket;
use App\Models\BracketMatch;
use App\Models\GameResult;
use App\Models\TournamentEvent;
use Illuminate\Support\Facades\DB;

class BracketService
{
    public function generate(TournamentEvent $event, string $seeding): Bracket
    {
        return DB::transaction(function () use ($event, $seeding) {
            $event = TournamentEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (! $event->tournament->registration_closed_at && now()->lt($event->tournament->registration_closes_at)) {
                throw new \DomainException('Close registration before generating the draw.');
            }
            if (Bracket::where('tournament_event_id', $event->id)->exists()) {
                throw new \DomainException('A draw already exists for this event.');
            }
            $entrants = $event->entries()->where('status', 'approved')->orderBy('id')->pluck('id')->all();
            if (count($entrants) < 2) {
                throw new \DomainException('At least two approved entries are required.');
            }
            if ($seeding === 'random') {
                shuffle($entrants);
            }
            $bracket = Bracket::create(['tournament_event_id' => $event->id, 'format' => $event->format, 'status' => 'draft']);
            $draw = match ($event->format) {
                'round_robin' => $this->roundRobin($entrants),
                'double_elim' => $this->doubleElimination($entrants),
                default => $this->singleElimination($entrants),
            };
            $ids = [];
            foreach ($draw as $index => $item) {
                $match = $bracket->matches()->create(collect($item)->except(['next', 'loser_next'])->all());
                $ids[$index] = $match->id;
            }
            foreach ($draw as $index => $item) {
                BracketMatch::whereKey($ids[$index])->update([
                    'next_match_id' => isset($item['next']) ? $ids[$item['next']] : null,
                    'loser_next_match_id' => isset($item['loser_next']) ? $ids[$item['loser_next']] : null,
                ]);
            }
            foreach ($bracket->matches()->where('is_bye', true)->get() as $bye) {
                $this->advance($bye);
            }
            $this->resolveLosersByes($bracket);

            return $bracket->load('matches', 'event');
        });
    }

    public function record(BracketMatch $match, int $winner, string $score, string $outcome, int $actorId): Bracket
    {
        return DB::transaction(function () use ($match, $winner, $score, $outcome, $actorId) {
            $match = BracketMatch::whereKey($match->id)->lockForUpdate()->firstOrFail();
            if ($match->winner_entry_id || ! $match->entry_a_id || ! $match->entry_b_id || ! in_array($winner, [$match->entry_a_id, $match->entry_b_id], true)) {
                throw new \DomainException('This match is not ready for that result.');
            }
            if ($outcome === 'played') {
                $games = array_map('trim', explode(',', $score));
                if (count($games) < 2 || count($games) > 3) {
                    throw new \DomainException('Enter two or three game scores.');
                }
                $wins = ['a' => 0, 'b' => 0];
                foreach ($games as $game) {
                    if (! preg_match('/^(\d{1,2})-(\d{1,2})$/', $game, $parts) || $parts[1] === $parts[2]) {
                        throw new \DomainException('Use scores such as 21-18, 21-15.');
                    }
                    $wins[(int) $parts[1] > (int) $parts[2] ? 'a' : 'b']++;
                }
                $side = $winner === $match->entry_a_id ? 'a' : 'b';
                if ($wins[$side] !== 2) {
                    throw new \DomainException('The score does not match the selected winner.');
                }
            }
            $match->update(['winner_entry_id' => $winner, 'score' => $score, 'outcome' => $outcome]);
            GameResult::create([
                'bracket_match_id' => $match->id, 'tournament_event_id' => $match->bracket->tournament_event_id,
                'category' => $match->bracket->event->name,
                'side_a' => [$match->entry_a_id], 'side_b' => [$match->entry_b_id], 'score' => $score,
                'winner' => $winner === $match->entry_a_id ? 'a' : 'b', 'outcome' => $outcome,
                'played_on' => today(), 'recorded_by' => $actorId,
            ]);
            $this->advance($match);
            $this->resolveLosersByes($match->bracket);
            DB::table('tournament_audit_logs')->insert([
                'tournament_id' => $match->bracket->event->tournament_id, 'actor_id' => $actorId,
                'action' => 'match.recorded', 'before' => null, 'after' => json_encode($match->fresh()->toArray()),
                'reason' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $match->bracket->load('matches', 'event');
        });
    }

    public function correct(BracketMatch $match, int $actorId, string $reason): Bracket
    {
        return DB::transaction(function () use ($match, $actorId, $reason) {
            $match = BracketMatch::whereKey($match->id)->lockForUpdate()->firstOrFail();
            if (! $match->winner_entry_id || $match->is_bye) {
                throw new \DomainException('There is no played result to correct.');
            }
            $affected = $this->descendants($match);
            $before = $match->toArray();
            foreach ($affected as $dependent) {
                GameResult::where('bracket_match_id', $dependent->id)->delete();
                $dependent->update(['winner_entry_id' => null, 'score' => null, 'outcome' => null, 'is_bye' => $dependent->side === 'winners' && $dependent->is_bye]);
            }
            // Rebuild all downstream slots from the surviving results. This
            // preserves an unaffected opponent fed by a sibling match.
            $all = $match->bracket->matches()->orderBy('id')->get();
            foreach ($all as $node) {
                if ($node->side !== 'group' && ! ($node->side === 'winners' && $node->round === 1)) {
                    $node->update(['entry_a_id' => null, 'entry_b_id' => null]);
                }
            }
            $processed = [];
            for ($pass = 0; $pass < $all->count(); $pass++) {
                $changed = false;
                foreach ($all as $node) {
                    $node->refresh();
                    if (isset($processed[$node->id]) || ! $node->winner_entry_id) {
                        continue;
                    }
                    if (! $node->is_bye && (! $node->entry_a_id || ! $node->entry_b_id)) {
                        continue;
                    }
                    $this->advance($node);
                    $processed[$node->id] = true;
                    $changed = true;
                }
                if (! $changed) {
                    break;
                }
            }
            $this->resolveLosersByes($match->bracket);
            DB::table('tournament_audit_logs')->insert([
                'tournament_id' => $match->bracket->event->tournament_id, 'actor_id' => $actorId,
                'action' => 'match.corrected', 'before' => json_encode($before), 'after' => json_encode($match->fresh()->toArray()),
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $match->bracket->load('matches', 'event');
        });
    }

    public function correctionImpact(BracketMatch $match): array
    {
        return array_map(fn (BracketMatch $item) => [
            'id' => $item->id, 'side' => $item->side, 'round' => $item->round,
            'slot' => $item->slot, 'has_result' => $item->winner_entry_id !== null && ! $item->is_bye,
        ], $this->descendants($match));
    }

    public function standings(Bracket $bracket): array
    {
        $groups = [];
        foreach ($bracket->matches()->where('side', 'group')->get() as $match) {
            foreach ([$match->entry_a_id, $match->entry_b_id] as $entryId) {
                $groups[$match->group_name][$entryId] ??= ['entry_id' => $entryId, 'played' => 0, 'won' => 0, 'lost' => 0, 'points' => 0];
                if ($match->winner_entry_id) {
                    $groups[$match->group_name][$entryId]['played']++;
                    $groups[$match->group_name][$entryId][$entryId === $match->winner_entry_id ? 'won' : 'lost']++;
                    if ($entryId === $match->winner_entry_id) {
                        $groups[$match->group_name][$entryId]['points'] += 3;
                    }
                }
            }
        }
        foreach ($groups as &$rows) {
            $rows = array_values($rows);
            usort($rows, fn ($a, $b) => [$b['points'], $b['won'], -$b['entry_id']] <=> [$a['points'], $a['won'], -$a['entry_id']]);
        }

        return $groups;
    }

    public function seedKnockout(Bracket $bracket): Bracket
    {
        return DB::transaction(function () use ($bracket) {
            $bracket = Bracket::whereKey($bracket->id)->lockForUpdate()->firstOrFail();
            if ($bracket->format !== 'round_robin' || $bracket->knockout_seeded) {
                throw new \DomainException('This group stage cannot be seeded again.');
            }
            if ($bracket->matches()->where('side', 'group')->whereNull('winner_entry_id')->exists()) {
                throw new \DomainException('Finish every group match before seeding knockout.');
            }
            $qualifiers = [];
            foreach ($this->standings($bracket) as $rows) {
                foreach (array_slice($rows, 0, 2) as $row) {
                    $qualifiers[] = $row['entry_id'];
                }
            }
            if (count($qualifiers) < 2) {
                throw new \DomainException('At least two qualifiers are required.');
            }
            $draw = $this->singleElimination($qualifiers);
            $ids = [];
            foreach ($draw as $index => $item) {
                $ids[$index] = $bracket->matches()->create(collect($item)->except(['next', 'loser_next'])->all())->id;
            }
            foreach ($draw as $index => $item) {
                if (isset($item['next'])) {
                    BracketMatch::whereKey($ids[$index])->update(['next_match_id' => $ids[$item['next']]]);
                }
            }
            foreach ($bracket->matches()->where('is_bye', true)->get() as $bye) {
                $this->advance($bye);
            }
            $bracket->update(['knockout_seeded' => true]);

            return $bracket->load('matches', 'event');
        });
    }

    public function reseed(Bracket $bracket, string $seeding): Bracket
    {
        return DB::transaction(function () use ($bracket, $seeding) {
            $bracket = Bracket::whereKey($bracket->id)->lockForUpdate()->firstOrFail();
            if ($bracket->status !== 'draft' || $bracket->matches()->where('is_bye', false)->whereNotNull('winner_entry_id')->exists()) {
                throw new \DomainException('Only an unplayed draft draw can be reseeded.');
            }
            $event = $bracket->event;
            $bracket->delete();

            return $this->generate($event, $seeding);
        });
    }

    private function singleElimination(array $entrants, string $side = 'winners'): array
    {
        $size = 2;
        while ($size < count($entrants)) {
            $size *= 2;
        }
        $order = [1];
        while (count($order) < $size) {
            $n = count($order) * 2;
            $next = [];
            foreach ($order as $seed) {
                array_push($next, $seed, $n + 1 - $seed);
            }
            $order = $next;
        }
        $draw = [];
        $rounds = [];
        for ($round = 1, $count = $size / 2; $count >= 1; $round++, $count /= 2) {
            for ($slot = 1; $slot <= $count; $slot++) {
                $a = $round === 1 ? ($entrants[$order[($slot - 1) * 2] - 1] ?? null) : null;
                $b = $round === 1 ? ($entrants[$order[($slot - 1) * 2 + 1] - 1] ?? null) : null;
                $bye = $round === 1 && (($a === null) !== ($b === null));
                $rounds[$round][$slot] = count($draw);
                $draw[] = ['side' => $side, 'round' => $round, 'slot' => $slot,
                    'entry_a_id' => $a, 'entry_b_id' => $b, 'winner_entry_id' => $bye ? ($a ?? $b) : null,
                    'score' => $bye ? 'Bye' : null, 'outcome' => $bye ? 'bye' : null, 'is_bye' => $bye];
            }
        }
        foreach ($rounds as $round => $slots) {
            foreach ($slots as $slot => $index) {
                if (isset($rounds[$round + 1][intdiv($slot + 1, 2)])) {
                    $draw[$index]['next'] = $rounds[$round + 1][intdiv($slot + 1, 2)];
                }
            }
        }

        return $draw;
    }

    private function roundRobin(array $entrants): array
    {
        $draw = [];
        $groupCount = (int) ceil(count($entrants) / 4);
        $base = intdiv(count($entrants), $groupCount);
        $extra = count($entrants) % $groupCount;
        $offset = 0;
        for ($group = 0; $group < $groupCount; $group++) {
            $size = $base + ($group < $extra ? 1 : 0);
            $players = array_slice($entrants, $offset, $size);
            $offset += $size;
            $slot = 1;
            foreach ($players as $i => $a) {
                foreach ($players as $j => $b) {
                    if ($i < $j) {
                        $draw[] = ['side' => 'group', 'round' => 1, 'slot' => $slot++, 'group_name' => chr(65 + $group),
                            'entry_a_id' => $a, 'entry_b_id' => $b];
                    }
                }
            }
        }

        return $draw;
    }

    private function doubleElimination(array $entrants): array
    {
        $winners = $this->singleElimination($entrants);
        $size = 2;
        while ($size < count($entrants)) {
            $size *= 2;
        }
        $rounds = (int) log($size, 2);
        if ($rounds < 2) {
            return $winners;
        }
        $draw = $winners;
        $losers = [];
        $playersNext = $size / 2;
        for ($round = 1; $round <= 2 * $rounds - 2; $round++) {
            $count = $round === 1 ? $size / 4 : ($round % 2 === 0 ? ($playersNext + $size / (2 ** ($round / 2 + 1))) / 2 : $playersNext / 2);
            $playersNext = $count;
            for ($slot = 1; $slot <= $count; $slot++) {
                $losers[$round][$slot] = count($draw);
                $draw[] = ['side' => 'losers', 'round' => $round, 'slot' => $slot];
            }
        }
        $final = count($draw);
        $draw[] = ['side' => 'grand_final', 'round' => 1, 'slot' => 1];
        foreach ($losers as $round => $slots) {
            foreach ($slots as $slot => $index) {
                $draw[$index]['next'] = isset($losers[$round + 1]) ? ($losers[$round + 1][$round === 1 ? $slot : intdiv($slot + 1, 2)] ?? null) : $final;
            }
        }
        foreach ($winners as $index => $match) {
            $round = $match['round'];
            $slot = $match['slot'];
            $draw[$index]['loser_next'] = $round === 1 ? ($losers[1][intdiv($slot + 1, 2)] ?? null) : ($losers[2 * ($round - 1)][$slot] ?? null);
            if ($round === $rounds) {
                $draw[$index]['next'] = $final;
            }
        }

        return $draw;
    }

    private function advance(BracketMatch $match): void
    {
        if (! $match->winner_entry_id) {
            return;
        }
        foreach (['next_match_id' => $match->winner_entry_id, 'loser_next_match_id' => $match->entry_a_id === $match->winner_entry_id ? $match->entry_b_id : $match->entry_a_id] as $destination => $entryId) {
            if (! $entryId || ! $match->$destination) {
                continue;
            }
            $target = BracketMatch::whereKey($match->$destination)->lockForUpdate()->first();
            if (! $target) {
                continue;
            }
            $column = $target->side === 'grand_final' ? ($match->side === 'losers' ? 'entry_b_id' : 'entry_a_id') : (! $target->entry_a_id ? 'entry_a_id' : 'entry_b_id');
            $target->update([$column => $entryId]);
        }
    }

    private function resolveLosersByes(Bracket $bracket): void
    {
        if ($bracket->format !== 'double_elim') {
            return;
        }
        do {
            $changed = false;
            foreach ($bracket->matches()->where('side', 'losers')->whereNull('winner_entry_id')->orderBy('round')->get() as $match) {
                if (($match->entry_a_id === null) === ($match->entry_b_id === null)) {
                    continue;
                }
                $feeders = $bracket->matches()->where(fn ($query) => $query->where('next_match_id', $match->id)->orWhere('loser_next_match_id', $match->id))->get();
                if ($feeders->isEmpty() || $feeders->contains(fn (BracketMatch $feeder) => $feeder->winner_entry_id === null)) {
                    continue;
                }
                $match->update(['winner_entry_id' => $match->entry_a_id ?? $match->entry_b_id, 'score' => 'Bye', 'outcome' => 'bye', 'is_bye' => true]);
                $this->advance($match);
                $changed = true;
            }
        } while ($changed);
    }

    private function descendants(BracketMatch $match): array
    {
        $found = [$match->id => $match];
        foreach ([$match->next_match_id, $match->loser_next_match_id] as $id) {
            if ($id && ! isset($found[$id])) {
                foreach ($this->descendants(BracketMatch::findOrFail($id)) as $child) {
                    $found[$child->id] = $child;
                }
            }
        }

        return array_values($found);
    }
}
