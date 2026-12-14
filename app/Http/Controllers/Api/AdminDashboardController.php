<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\EventEntry;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);

        $today = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $paymentTrend = [];
        for ($offset = 5; $offset >= 0; $offset--) {
            $month = $monthStart->copy()->subMonths($offset);
            $paymentTrend[] = [
                'period' => $month->format('Y-m'),
                'label' => $month->format('M'),
                'total' => (int) Payment::where('status', 'completed')
                    ->whereBetween('completed_at', [$month, $month->copy()->endOfMonth()])
                    ->sum('amount'),
            ];
        }

        return $this->ok([
            'generated_at' => now()->toIso8601String(),
            'clubs' => Club::count(),
            'players' => Player::count(),
            'confirmed_payments_this_year' => (int) Payment::where('status', 'completed')
                ->whereDate('completed_at', '>=', now()->startOfYear()->toDateString())
                ->whereDate('completed_at', '<=', now()->endOfYear()->toDateString())
                ->sum('amount'),
            'payment_trend' => $paymentTrend,
            'pending_memberships' => Membership::where('status', 'pending')->count(),
            'pending_players' => Player::where('status', 'pending')->count(),
            'pending_payments' => Payment::where('status', 'pending')->count(),
            'pending_event_entries' => EventEntry::where('status', 'pending_review')->count(),
            'upcoming_tournaments' => Tournament::query()
                ->where('status', 'published')
                ->whereDate('end_date', '>=', $today->toDateString())
                ->orderBy('start_date')
                ->limit(4)
                ->get(['id', 'name', 'start_date', 'end_date', 'venue', 'status']),
            'upcoming_tournaments_count' => Tournament::query()
                ->where('status', 'published')
                ->whereDate('end_date', '>=', $today->toDateString())
                ->count(),
        ]);
    }
}
