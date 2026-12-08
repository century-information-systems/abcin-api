<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MatchOutcome;
use App\Enums\PlayerCategory;
use Database\Factories\MatchResultFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchResult extends Model
{
    /** @use HasFactory<MatchResultFactory> */
    use HasFactory;

    protected $fillable = [
        'player_id', 'opponent_id', 'opponent_name', 'category', 'result',
        'points', 'tournament_name', 'played_on', 'recorded_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'category' => PlayerCategory::class,
            'result' => MatchOutcome::class,
            'played_on' => 'date',
            'points' => 'integer',
        ];
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function opponent(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'opponent_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
