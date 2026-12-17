<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\Zone;
use App\Models\Club;
use App\Models\Player;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The customisable breakdown behind the Super Admin dashboard chart: pick a
 * metric (players or clubs) and an axis to group it by.
 *
 * Kept separate from AdminReportService, which answers one fixed set of
 * questions for the insights page. This one exists to be re-sliced on demand,
 * so the grouping is data rather than a method per combination.
 */
class AdminChartService
{
    /**
     * Every grouping the endpoint will accept. The request validates against
     * these keys, which matters because the column names reach selectRaw().
     *
     * @return array<string, array{label: string, metrics: list<string>}>
     */
    public static function groupings(): array
    {
        return [
            'state' => ['label' => 'State', 'metrics' => ['clubs', 'players']],
            'zone' => ['label' => 'Geopolitical zone', 'metrics' => ['clubs', 'players']],
            'status' => ['label' => 'Status', 'metrics' => ['clubs', 'players']],
            'gender' => ['label' => 'Gender', 'metrics' => ['players']],
            'category' => ['label' => 'Category', 'metrics' => ['players']],
            'club' => ['label' => 'Club', 'metrics' => ['players']],
            'month' => ['label' => 'Month joined', 'metrics' => ['clubs', 'players']],
        ];
    }

    /**
     * @return array{metric: string, group_by: string, label: string, rows: list<array{label: string, count: int}>}
     */
    public function distribution(string $metric, string $groupBy, ?int $limit = null): array
    {
        $rows = match ($metric) {
            'clubs' => $this->clubRows($groupBy),
            'players' => $this->playerRows($groupBy),
            default => collect(),
        };

        // A long tail of one-club states makes an unreadable chart, so the
        // open-ended groupings are capped and the remainder rolled up rather
        // than silently dropped — a total that doesn't add up is worse than a
        // slightly coarser chart.
        if ($limit !== null && $rows->count() > $limit) {
            $head = $rows->take($limit);
            $rest = $rows->skip($limit);
            $rows = $head->push([
                'label' => 'Other ('.$rest->count().')',
                'count' => (int) $rest->sum('count'),
            ]);
        }

        return [
            'metric' => $metric,
            'group_by' => $groupBy,
            'label' => self::groupings()[$groupBy]['label'] ?? $groupBy,
            'rows' => $rows->values()->all(),
        ];
    }

    /**
     * @return Collection<int, array{label: string, count: int}>
     */
    private function clubRows(string $groupBy): Collection
    {
        return match ($groupBy) {
            'state' => $this->tally(Club::query(), 'state', 'No state recorded'),
            'status' => $this->tally(Club::query(), 'status', 'Unknown'),
            'zone' => $this->byZone($this->tally(Club::query(), 'state', '')),
            'month' => $this->byMonth(Club::query()),
            default => collect(),
        };
    }

    /**
     * @return Collection<int, array{label: string, count: int}>
     */
    private function playerRows(string $groupBy): Collection
    {
        return match ($groupBy) {
            'gender' => $this->tally(Player::query(), 'gender', 'Not recorded'),
            'category' => $this->tally(Player::query(), 'category', 'Not set'),
            'status' => $this->tally(Player::query(), 'status', 'Unknown'),
            'month' => $this->byMonth(Player::query()),
            // A player's state and club both come through their membership,
            // so these two group across the join rather than off the player.
            'state' => $this->throughClub('clubs.state', 'No club yet'),
            'club' => $this->throughClub('clubs.name', 'No club yet'),
            'zone' => $this->byZone($this->throughClub('clubs.state', '')),
            default => collect(),
        };
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Collection<int, array{label: string, count: int}>
     */
    private function tally(Builder $query, string $column, string $blankLabel): Collection
    {
        $raw = $query
            ->selectRaw("{$column} as bucket, COUNT(*) as total")
            ->groupBy($column)
            ->get();

        // Accumulate rather than map: SQL groups '' and NULL separately, and
        // imported rows use '' where self-registered ones use NULL, so both
        // have to fold into one "not recorded" bucket and have their counts
        // ADDED. Keying them straight into a map would silently keep only
        // whichever came last.
        $totals = [];
        foreach ($raw as $row) {
            $bucket = (string) ($row->bucket ?? '');
            $label = $bucket === '' ? $blankLabel : self::humanize($bucket);
            $totals[$label] = ($totals[$label] ?? 0) + (int) $row->total;
        }

        return collect($totals)
            ->sortDesc()
            ->map(fn (int $count, string $label) => ['label' => $label, 'count' => $count])
            ->values();
    }

    /**
     * Players counted once each, through their non-rejected memberships.
     *
     * @return Collection<int, array{label: string, count: int}>
     */
    private function throughClub(string $column, string $blankLabel): Collection
    {
        $rows = Player::query()
            ->leftJoin('memberships', function ($join) {
                $join->on('memberships.player_id', '=', 'players.id')
                    ->where('memberships.status', '!=', MembershipStatus::Rejected->value);
            })
            ->leftJoin('clubs', 'clubs.id', '=', 'memberships.club_id')
            ->selectRaw("COALESCE({$column}, '') as bucket, COUNT(DISTINCT players.id) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        // COALESCE already folds NULL to '' in the query, but a club genuinely
        // named '' would collide with it, so accumulate here too.
        $totals = [];
        foreach ($rows as $bucket => $total) {
            $label = ((string) $bucket) === '' ? $blankLabel : (string) $bucket;
            $totals[$label] = ($totals[$label] ?? 0) + (int) $total;
        }

        return collect($totals)
            ->sortDesc()
            ->map(fn (int $count, string $label) => ['label' => $label, 'count' => $count])
            ->values();
    }

    /**
     * @param  Collection<int, array{label: string, count: int}>  $stateRows
     * @return Collection<int, array{label: string, count: int}>
     */
    private function byZone(Collection $stateRows): Collection
    {
        $zoneOf = [];
        foreach (Zone::cases() as $zone) {
            foreach ($zone->states() as $state) {
                $zoneOf[$state] = $zone->value;
            }
        }

        $totals = array_fill_keys(array_map(fn (Zone $zone) => $zone->value, Zone::cases()), 0);
        $unplaced = 0;

        foreach ($stateRows as $row) {
            $zone = $zoneOf[$row['label']] ?? null;
            if ($zone === null) {
                $unplaced += $row['count'];

                continue;
            }
            $totals[$zone] += $row['count'];
        }

        $rows = collect($totals)->map(fn (int $count, string $label) => ['label' => $label, 'count' => $count])->values();

        return $unplaced > 0
            ? $rows->push(['label' => 'No zone', 'count' => $unplaced])
            : $rows;
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Collection<int, array{label: string, count: int}>
     */
    private function byMonth(Builder $query): Collection
    {
        $since = now()->startOfMonth()->subMonths(11);

        $counts = $query
            ->where('created_at', '>=', $since)
            ->get(['created_at'])
            ->groupBy(fn ($row) => $row->created_at->format('Y-m'))
            ->map->count();

        // Every month in the window, including the empty ones — a gap in a
        // time series has to read as zero, not as a missing bar.
        return collect(range(0, 11))
            ->map(function (int $offset) use ($since, $counts) {
                $month = $since->copy()->addMonths($offset);

                return [
                    'label' => $month->format('M Y'),
                    'count' => (int) ($counts[$month->format('Y-m')] ?? 0),
                ];
            });
    }

    private static function humanize(string $value): string
    {
        return ucfirst(str_replace('_', ' ', $value));
    }
}
