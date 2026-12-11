<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Zone;
use Database\Factories\CoordinatorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Coordinator extends Model
{
    /** @use HasFactory<CoordinatorFactory> */
    use HasFactory;

    protected $fillable = ['name', 'role', 'zone', 'state', 'email', 'phone', 'bio'];

    /**
     * The login account this coordinator was assigned (null = still just a
     * public bio listing, same as an unclaimed Club/Player). Not mass
     * assignable — only CoordinatorService::assignLogin() sets it.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> every state this coordinator's zone covers */
    public function zoneStates(): array
    {
        return Zone::tryFrom($this->zone)?->states() ?? [];
    }

    public function coversState(?string $state): bool
    {
        return $state !== null && in_array($state, $this->zoneStates(), true);
    }
}
