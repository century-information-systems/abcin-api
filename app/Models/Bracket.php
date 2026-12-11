<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bracket extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['knockout_seeded' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TournamentEvent::class, 'tournament_event_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(BracketMatch::class);
    }
}
