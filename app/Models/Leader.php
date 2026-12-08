<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeaderGroup;
use App\Services\FileStorageService;
use App\Services\LeaderService;
use Database\Factories\LeaderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Leader extends Model
{
    /** @use HasFactory<LeaderFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'group',
        'position',
        'photo_path',
        'bio',
        'term_start',
        'term_end',
        'sort_order',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'group' => LeaderGroup::class,
            'term_start' => 'date',
            'term_end' => 'date',
            'is_published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Leader $leader) {
            Storage::disk(FileStorageService::PUBLIC_DISK)->deleteDirectory(LeaderService::folder($leader));
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
