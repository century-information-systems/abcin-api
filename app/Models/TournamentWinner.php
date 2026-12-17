<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A champion of a tournament. `player_name` is always set and is what gets
 * displayed; `player_id` links to the ABCIN registry when the winner happens
 * to be in it, which an international or pre-registry champion will not be.
 */
class TournamentWinner extends Model
{
    protected $guarded = [];

    protected $appends = ['photo_url'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'sort_order' => 'integer'];
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return app(FileStorageService::class)->publicUrl($this->photo_path);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TournamentEvent::class, 'tournament_event_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
