<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentEvent extends Model
{
    protected $guarded = [];

    protected $appends = ['active_entries_count', 'waitlist_count', 'places_left'];

    public function getActiveEntriesCountAttribute(): int
    {
        return $this->entries()->whereIn('status', ['awaiting_partner', 'payment_due', 'pending_review', 'approved'])->count();
    }

    public function getWaitlistCountAttribute(): int
    {
        return $this->entries()->where('status', 'waitlisted')->count();
    }

    public function getPlacesLeftAttribute(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->active_entries_count);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(EventEntry::class);
    }
}
