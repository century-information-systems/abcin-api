<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventEntry extends Model
{
    protected $guarded = [];

    protected $appends = ['refund_review_required'];

    public function getRefundReviewRequiredAttribute(): bool
    {
        if ($this->status !== 'rejected') {
            return false;
        }

        return TournamentPayment::where('tournament_id', $this->event->tournament_id)
            ->whereIn('player_id', array_filter([$this->player_id, $this->partner_id]))
            ->where('refund_review_required', true)->exists();
    }

    protected function casts(): array
    {
        return ['offered_at' => 'datetime', 'partner_accepted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TournamentEvent::class, 'tournament_event_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'partner_id');
    }
}
