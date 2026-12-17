<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\PlayerCategory;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Full player registration. `player_code` is minted by
 * PlayerService::verify() (see makeCode()), not at creation: a club can add
 * a member, or a player can self-register, long before ABCIN verifies them,
 * and the code is the public ABCIN identifier, not an internal row id.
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
        'player_code',
        'photo_path',
        'verified_at',
        'verified_by',
        'nin_verified_at',
        'nin_verification_status',
        'nin_verification_data',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'category' => PlayerCategory::class,
            'verified_at' => 'datetime',
            'nin_verified_at' => 'datetime',
            'nin_verification_data' => 'array',
        ];
    }

    /** "P-2026-001" — the year a player was verified, then their row id. */
    public static function makeCode(Player $player): string
    {
        return 'P-'.now()->format('Y').'-'.str_pad((string) $player->id, 3, '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** M7 — dues this player paid, one row per club they owed (primary and/or secondary). */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /** M9 — every match this player played, win or loss. */
    public function matchResults(): HasMany
    {
        return $this->hasMany(MatchResult::class);
    }

    /** The club shown alongside a player's name (rankings, directories): their approved primary club, if any. */
    public function primaryClub(): ?Club
    {
        return $this->memberships
            ->first(fn (Membership $m) => $m->type === MembershipType::Primary && $m->status === MembershipStatus::Approved)
            ?->club;
    }

    /** Mirrors Club::isOwnedBy — M7's PaymentPolicy delegates to this uniformly. */
    public function isOwnedBy(User $user): bool
    {
        return $this->user_id !== null && $this->user_id === $user->id;
    }
}
