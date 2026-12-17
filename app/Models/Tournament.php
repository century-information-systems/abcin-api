<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    protected $guarded = [];

    protected $appends = ['banner_url', 'rules_url'];

    public function getBannerUrlAttribute(): ?string
    {
        return app(FileStorageService::class)->publicUrl($this->banner_path);
    }

    public function getRulesUrlAttribute(): ?string
    {
        return app(FileStorageService::class)->publicUrl($this->rules_path);
    }

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'registration_opens_at' => 'datetime', 'registration_closes_at' => 'datetime', 'registration_closed_at' => 'datetime'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(TournamentEvent::class);
    }

    /** Champions, best first. Only position 1 is captured today. */
    public function winners(): HasMany
    {
        return $this->hasMany(TournamentWinner::class)->orderBy('position')->orderBy('sort_order');
    }
}
