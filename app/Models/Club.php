<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClubStatus;
use App\Enums\DuesCadence;
use App\Enums\OfficialRole;
use App\Services\ClubService;
use App\Services\FileStorageService;
use Database\Factories\ClubFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Club extends Model
{
    /** @use HasFactory<ClubFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'address',
        'state',
        'logo_path',
        'cac_document_path',
        'chairman_name',
        'registration_date',
        'status',
        'is_existing',
        'dues_amount_kobo',
        'dues_cadence',
    ];

    protected function casts(): array
    {
        return [
            'registration_date' => 'date',
            'status' => ClubStatus::class,
            'dues_cadence' => DuesCadence::class,
            'is_existing' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // The code needs the row id, so it's assigned right after insert.
        static::created(function (Club $club) {
            if ($club->club_code === null) {
                $club->forceFill(['club_code' => self::makeCode($club->name, $club->id)])->saveQuietly();
            }
        });

        // Every club file lives under clubs/{id} — remove the whole folder
        // (logo, CAC, officials' IDs) with the club.
        static::deleting(function (Club $club) {
            Storage::disk(FileStorageService::PUBLIC_DISK)->deleteDirectory(ClubService::folder($club));
            Storage::disk(FileStorageService::PRIVATE_DISK)->deleteDirectory(ClubService::folder($club));
        });
    }

    /**
     * "Lagos Badminton Club" + id 1 → "LBC-001". Initials of the first three
     * words (or the first three letters of a one-word name), then the row id
     * — the id is what guarantees uniqueness, the prefix is just readable.
     */
    public static function makeCode(string $name, int $id): string
    {
        $words = preg_split('/[^A-Za-z]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $prefix = count($words) >= 2
            ? implode('', array_map(fn (string $word) => $word[0], array_slice($words, 0, 3)))
            : substr($words[0] ?? 'CLB', 0, 3);

        return Str::upper($prefix).'-'.str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function officials(): HasMany
    {
        return $this->hasMany(ClubOfficial::class);
    }

    public function chairman(): HasOne
    {
        return $this->hasOne(ClubOfficial::class)->where('role', OfficialRole::Chairman->value);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** M7 — registration/renewal fees this club paid, plus every player_dues paid to it. */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id !== null && $this->user_id === $user->id;
    }
}
