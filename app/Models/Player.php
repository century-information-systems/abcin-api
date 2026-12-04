<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlayerCategory;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Minimal in M3 (enough for a club's member roster) — M4 builds the full
 * player registration on top of this model.
 */
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'email',
        'phone',
        'gender',
        'date_of_birth',
        'nin',
        'category',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'category' => PlayerCategory::class,
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Player $player) {
            if ($player->player_code === null) {
                $code = 'P-'.$player->created_at->format('Y').'-'.str_pad((string) $player->id, 3, '0', STR_PAD_LEFT);
                $player->forceFill(['player_code' => $code])->saveQuietly();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
