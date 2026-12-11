<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Club;
use App\Models\EventEntry;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPayment;
use Carbon\CarbonImmutable;

class AdminReportService
{
    public function window(array $period): array
    {
        if (($period['scope'] ?? null) === 'all') {
            $earliest = collect([
                Club::min('created_at'), Player::min('created_at'), EventEntry::min('created_at'),
                Payment::where('status', 'completed')->min('completed_at'),
                TournamentPayment::where('status', 'completed')->min('completed_at'),
            ])->filter()->min();
            $start = $earliest ? CarbonImmutable::parse($earliest, 'UTC')->setTimezone('Africa/Lagos')->startOfDay() : CarbonImmutable::now('Africa/Lagos')->startOfMonth();
            $end = CarbonImmutable::now('Africa/Lagos')->addDay()->startOfDay();

            return [$start->utc(), $end->utc(), 'All time'];
        }
        if (isset($period['from'], $period['to'])) {
            $start = CarbonImmutable::parse($period['from'], 'Africa/Lagos')->startOfDay();
            $end = CarbonImmutable::parse($period['to'], 'Africa/Lagos')->addDay()->startOfDay();

            return [$start->utc(), $end->utc(), $start->format('d M Y').' – '.$end->subDay()->format('d M Y')];
        }
        $months = (int) ($period['months'] ?? 6);
        $end = CarbonImmutable::now('Africa/Lagos')->startOfMonth()->addMonth();
        $start = $end->subMonths($months);

        return [$start->utc(), $end->utc(), "Last {$months} months"];
    }

    public function summary(array $period): array
    {
        [$from, $to, $label] = $this->window($period);
        $monthStarts = collect();
        $cursor = $from->setTimezone('Africa/Lagos')->startOfMonth();
        $lastMonth = $to->subMicrosecond()->setTimezone('Africa/Lagos')->startOfMonth();
        while ($cursor <= $lastMonth) {
            $monthStarts->push($cursor);
            $cursor = $cursor->addMonth();
        }
        $totals = ['club_registration' => 0, 'club_renewal' => 0, 'player_dues' => 0, 'tournament_fee' => 0];
        $collections = [];
        $registrations = [];
        foreach ($monthStarts as $month) {
            $start = $month->utc()->max($from);
            $end = $month->addMonth()->utc()->min($to);
            $byType = Payment::where('status', 'completed')->whereNotNull('completed_at')->where('completed_at', '>=', $start)->where('completed_at', '<', $end)
                ->selectRaw('type, SUM(amount) as amount')->groupBy('type')->pluck('amount', 'type');
            $tournament = (int) TournamentPayment::where('status', 'completed')->whereNotNull('completed_at')->where('completed_at', '>=', $start)->where('completed_at', '<', $end)->sum('amount_kobo');
            foreach (['club_registration', 'club_renewal', 'player_dues'] as $type) {
                $totals[$type] += (int) ($byType[$type] ?? 0);
            }
            $totals['tournament_fee'] += $tournament;
            $amount = (int) $byType->sum() + $tournament;
            $period = $month->format('M Y');
            $collections[] = ['period' => $period, 'amount' => $amount, 'club_amount' => (int) $byType->sum(), 'tournament_amount' => $tournament];
            $registrations[] = ['period' => $period, 'count' => Player::where('created_at', '>=', $start)->where('created_at', '<', $end)->count()];
        }

        $counts = fn ($model, $column) => $model::selectRaw("{$column}, COUNT(*) as total")->groupBy($column)->pluck('total', $column);
        $breakdown = fn ($key, $title, $values, $labels) => [
            'key' => $key, 'title' => $title,
            'rows' => collect($labels)->map(fn ($label, $value) => ['label' => $label, 'count' => (int) ($values[$value] ?? 0)])->values()->all(),
        ];
        $clubs = $counts(Club::class, 'status');
        $players = $counts(Player::class, 'category');
        $tournaments = $counts(Tournament::class, 'status');
        $entries = $counts(EventEntry::class, 'status');
        $overdue = 0;
        Club::where('status', 'active')->select(['id', 'is_existing', 'registration_date'])->orderBy('id')->chunkById(100, function ($batch) use (&$overdue) {
            foreach ($batch as $club) {
                if (app(PaymentService::class)->standingReason($club) === 'renewal_overdue') {
                    $overdue++;
                }
            }
        });
        $gross = array_sum($totals);
        $tile = fn ($key, $label, $value, $hint, $tone = 'neutral') => [
            'key' => $key, 'label' => $label, 'value' => $value,
            'display' => $key === 'gross_collections' ? '₦'.number_format($value / 100, 2) : number_format($value),
            'hint' => $hint, 'tone' => $tone,
        ];

        return [
            'generated_at' => now()->toIso8601String(), 'months' => $period['months'] ?? null,
            'period_label' => $label,
            'period_start' => $from->toIso8601String(), 'period_end_exclusive' => $to->toIso8601String(),
            'tiles' => [
                $tile('active_clubs', 'Active clubs', (int) ($clubs['active'] ?? 0), 'Current · all time'),
                $tile('pending_clubs', 'Clubs awaiting approval', (int) ($clubs['pending'] ?? 0), 'Current', 'warning'),
                $tile('verified_players', 'Verified players', Player::where('status', 'active')->whereNotNull('verified_at')->count(), 'Current · all time'),
                $tile('pending_players', 'Players awaiting verification', Player::where('status', 'pending')->count(), 'Current', 'warning'),
                $tile('new_players', 'New players', Player::where('created_at', '>=', $from)->where('created_at', '<', $to)->count(), $label),
                $tile('gross_collections', 'Gross collections', $gross, $label, 'positive'),
                $tile('overdue_renewals', 'Overdue club renewals', $overdue, 'Current', 'warning'),
                $tile('entries_review', 'Entries awaiting review', (int) ($entries['pending_review'] ?? 0), 'Current', 'warning'),
            ],
            'clubs_by_status' => $breakdown('clubs_by_status', 'Club status', $clubs, ['pending' => 'Pending', 'active' => 'Active', 'suspended' => 'Suspended']),
            'players_by_category' => $breakdown('players_by_category', 'Player category', $players, ['active' => 'Active', 'veteran' => 'Veteran']),
            'tournaments_by_status' => $breakdown('tournaments_by_status', 'Tournament status', $tournaments, ['draft' => 'Draft', 'published' => 'Published', 'completed' => 'Completed']),
            'entries_by_status' => $breakdown('entries_by_status', 'Tournament entries', $entries, ['awaiting_partner' => 'Partner invitation', 'payment_due' => 'Payment due', 'pending_review' => 'Awaiting review', 'approved' => 'Approved', 'waitlisted' => 'Waitlisted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn']),
            'collections_by_type' => $totals,
            'revenue_by_period' => ['key' => 'revenue_by_period', 'title' => 'Gross collections by month', 'points' => $collections, 'total' => $gross, 'club_total' => $gross - $totals['tournament_fee'], 'tournament_total' => $totals['tournament_fee']],
            'player_registrations_by_period' => ['title' => 'New players by month', 'points' => $registrations, 'total' => array_sum(array_column($registrations, 'count'))],
        ];
    }
}
