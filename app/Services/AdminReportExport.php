<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Club;
use App\Models\Payment;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReportExport
{
    public const KINDS = ['clubs', 'players', 'payments', 'tournament-entries', 'summary'];

    public function download(string $kind, array $period, AdminReportService $reports): StreamedResponse
    {
        [$from, $to] = $reports->window($period);
        $suffix = isset($period['months']) ? $period['months'].'m' : (isset($period['scope']) ? 'all' : $period['from'].'-to-'.$period['to']);
        $filename = "abcin-{$kind}-{$suffix}-".now('Africa/Lagos')->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($kind, $period, $from, $to, $reports) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ABCIN report', $kind]);
            fputcsv($out, ['Period start (Africa/Lagos)', $from->setTimezone('Africa/Lagos')->toDateString()]);
            fputcsv($out, ['Period end (exclusive, Africa/Lagos)', $to->setTimezone('Africa/Lagos')->toDateString()]);
            fputcsv($out, ['Generated at (Africa/Lagos)', now('Africa/Lagos')->toDateTimeString()]);
            fputcsv($out, []);

            if ($kind === 'summary') {
                $data = $reports->summary($period);
                fputcsv($out, ['Measure', 'Value', 'Scope']);
                foreach ($data['tiles'] as $tile) {
                    $this->row($out, [$tile['label'], $tile['value'], $tile['hint']]);
                }
                foreach ($data['collections_by_type'] as $type => $amount) {
                    $this->row($out, ['Collection: '.str_replace('_', ' ', $type), $amount, 'Kobo · selected period']);
                }
                fputcsv($out, []);
                fputcsv($out, ['Month', 'Gross collections (kobo)', 'Club payments (kobo)', 'Tournament fees (kobo)', 'New players']);
                foreach ($data['revenue_by_period']['points'] as $index => $point) {
                    $this->row($out, [$point['period'], $point['amount'], $point['club_amount'], $point['tournament_amount'], $data['player_registrations_by_period']['points'][$index]['count']]);
                }
            } elseif ($kind === 'clubs') {
                fputcsv($out, ['Club ID', 'Club code', 'Name', 'State', 'Status', 'Existing club', 'Email', 'Phone', 'Registered at']);
                foreach (Club::with('user')->where('created_at', '>=', $from)->where('created_at', '<', $to)->lazyById(200) as $club) {
                    $this->row($out, [$club->id, $club->club_code, $club->name, $club->state, $club->status->value, $club->is_existing ? 'Yes' : 'No', $club->user?->email, $club->user?->phone, $club->created_at]);
                }
            } elseif ($kind === 'players') {
                fputcsv($out, ['Player ID', 'Player code', 'Name', 'Category', 'Status', 'Email', 'Phone', 'Registered at', 'Verified at']);
                foreach (Player::where('created_at', '>=', $from)->where('created_at', '<', $to)->orderBy('id')->cursor() as $player) {
                    $this->row($out, [$player->id, $player->player_code, $player->name, $player->category?->value, $player->status, $player->email, $player->phone, $player->created_at, $player->verified_at]);
                }
            } elseif ($kind === 'payments') {
                fputcsv($out, ['Source', 'Payment ID', 'Type', 'Gross amount (kobo)', 'Payer', 'Recipient', 'Completed at']);
                foreach (Payment::with(['payable', 'club'])->where('status', 'completed')->where('completed_at', '>=', $from)->where('completed_at', '<', $to)->lazyById(200) as $payment) {
                    $this->row($out, ['Club payment', $payment->id, $payment->type->value, $payment->amount, $payment->payable?->name, $payment->type->value === 'player_dues' ? $payment->club?->name : 'ABCIN', $payment->completed_at]);
                }
                $tournaments = DB::table('tournament_payments as tp')->join('players as p', 'p.id', '=', 'tp.player_id')->join('tournaments as t', 't.id', '=', 'tp.tournament_id')
                    ->where('tp.status', 'completed')->where('tp.completed_at', '>=', $from)->where('tp.completed_at', '<', $to)
                    ->select('tp.id', 'tp.amount_kobo', 'tp.completed_at', 'p.name as player_name', 't.name as tournament_name')->orderBy('tp.id')->cursor();
                foreach ($tournaments as $payment) {
                    $this->row($out, ['Tournament fee', $payment->id, 'tournament_fee', $payment->amount_kobo, $payment->player_name, 'ABCIN · '.$payment->tournament_name, $payment->completed_at]);
                }
            } else {
                fputcsv($out, ['Entry ID', 'Tournament', 'Event', 'Player', 'Partner', 'Status', 'Registered at', 'Reviewed at']);
                $entries = DB::table('event_entries as ee')->join('tournament_events as te', 'te.id', '=', 'ee.tournament_event_id')
                    ->join('tournaments as t', 't.id', '=', 'te.tournament_id')->join('players as p', 'p.id', '=', 'ee.player_id')
                    ->leftJoin('players as partner', 'partner.id', '=', 'ee.partner_id')
                    ->where('ee.created_at', '>=', $from)->where('ee.created_at', '<', $to)
                    ->select('ee.id', 't.name as tournament', 'te.name as event', 'p.name as player', 'partner.name as partner', 'ee.status', 'ee.created_at', 'ee.reviewed_at')->orderBy('ee.id')->cursor();
                foreach ($entries as $entry) {
                    $this->row($out, [$entry->id, $entry->tournament, $entry->event, $entry->player, $entry->partner, $entry->status, $entry->created_at, $entry->reviewed_at]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function row($out, array $values): void
    {
        fputcsv($out, array_map(function ($value) {
            $text = (string) ($value ?? '');

            return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $text) ? "'".$text : $text;
        }, $values));
    }
}
