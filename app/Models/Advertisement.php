<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdPlacement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Advertisement extends Model
{
    /** Admins enter and read advert dates as Lagos calendar days. */
    public const TIMEZONE = 'Africa/Lagos';

    public const STATUSES = ['scheduled', 'live', 'paused', 'expired'];

    protected $fillable = [
        'title', 'advertiser', 'placement', 'image_path', 'mobile_image_path',
        'alt_text', 'link_url', 'starts_at', 'ends_at', 'priority', 'is_active',
        'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'placement' => AdPlacement::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Active, and inside its start/end window right now. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now());
    }

    /** Filter by the computed status (see {@see self::status()}). */
    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'paused' => $query->where('is_active', false),
            'scheduled' => $query->where('is_active', true)->where('starts_at', '>', now()),
            'expired' => $query->where('is_active', true)->where('ends_at', '<', now()),
            'live' => $query->live(),
            default => $query,
        };
    }

    /** paused → scheduled → live → expired; a paused advert reads as paused whatever its dates. */
    public function status(): string
    {
        if (! $this->is_active) {
            return 'paused';
        }

        if ($this->starts_at->isFuture()) {
            return 'scheduled';
        }

        return $this->ends_at->isPast() ? 'expired' : 'live';
    }
}
