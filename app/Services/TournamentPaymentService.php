<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EventEntry;
use App\Models\Player;
use App\Models\TournamentPayment;
use App\Services\Paystack\PaystackClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TournamentPaymentService
{
    public function __construct(private readonly PaystackClient $paystack, private readonly TournamentService $tournaments) {}

    public function initialize(EventEntry $entry, Player $player, string $email, string $callback): array
    {
        if (! in_array($player->id, array_filter([$entry->player_id, $entry->partner_id]), true) || $entry->status !== 'payment_due') {
            throw new \DomainException('This entry is not ready for your payment.');
        }
        if ($email === '') {
            throw new \DomainException('Add an email address to your account before paying.');
        }
        $event = $entry->event;
        $tournament = $event->tournament;
        if ($tournament->fee_model === 'free') {
            throw new \DomainException('This tournament is free.');
        }
        $eventId = $tournament->fee_model === 'per_event' ? $event->id : null;
        $slot = $eventId ? "event:{$eventId}" : "tournament:{$tournament->id}";
        $amount = $eventId ? $event->fee_kobo : $tournament->tournament_fee_kobo;
        if ($amount < 1) {
            throw new \DomainException('A paid entry needs a positive fee.');
        }
        $payment = TournamentPayment::where('player_id', $player->id)->where('slot_key', $slot)->first();
        if ($payment?->status === 'completed') {
            $this->tournaments->refreshPaymentState($entry);
            throw new \DomainException('This fee has already been paid.');
        }
        if ($payment?->status === 'pending' && $payment->authorization_url) {
            return ['payment_id' => $payment->id, 'authorization_url' => $payment->authorization_url];
        }
        $reference = 'ABCIN-EVENT-'.Str::upper(Str::random(12));
        $payment ??= new TournamentPayment;
        $payment->fill(['tournament_id' => $tournament->id, 'tournament_event_id' => $eventId, 'player_id' => $player->id, 'slot_key' => $slot, 'amount_kobo' => $amount, 'status' => 'pending', 'paystack_reference' => $reference]);
        $payment->save();
        $separator = str_contains($callback, '?') ? '&' : '?';
        try {
            $transaction = $this->paystack->initializeTransaction($email, $amount, $reference, $callback.$separator.'tournament_payment_id='.$payment->id);
            $payment->update(['authorization_url' => $transaction['authorization_url']]);
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed']);
            throw $e;
        }

        return ['payment_id' => $payment->id, 'authorization_url' => $transaction['authorization_url']];
    }

    public function verify(TournamentPayment $payment): TournamentPayment
    {
        return DB::transaction(function () use ($payment) {
            $payment = TournamentPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'completed') {
                return $payment;
            }
            $verified = $this->paystack->verifyTransaction($payment->paystack_reference);
            if (($verified['status'] ?? null) === 'success' && ($verified['reference'] ?? null) === $payment->paystack_reference && (int) ($verified['amount'] ?? -1) === $payment->amount_kobo) {
                $payment->update(['status' => 'completed', 'completed_at' => now()]);
                EventEntry::with('event.tournament')->whereHas('event', fn ($q) => $q->where('tournament_id', $payment->tournament_id))
                    ->where(fn ($q) => $q->where('player_id', $payment->player_id)->orWhere('partner_id', $payment->player_id))
                    ->where('status', 'payment_due')->get()->each(fn ($entry) => $this->tournaments->refreshPaymentState($entry));
            }

            return $payment->fresh();
        });
    }
}
