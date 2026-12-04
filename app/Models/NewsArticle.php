<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NewsStatus;
use App\Services\FileStorageService;
use App\Services\NewsService;
use Database\Factories\NewsArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class NewsArticle extends Model
{
    /** @use HasFactory<NewsArticleFactory> */
    use HasFactory;

    protected $fillable = [
        'author_id',
        'title',
        'slug',
        'cover_image_path',
        'body',
        'category',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => NewsStatus::class,
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (NewsArticle $article) {
            Storage::disk(FileStorageService::PUBLIC_DISK)->deleteDirectory(NewsService::folder($article));
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function isPublished(): bool
    {
        return $this->status === NewsStatus::Published;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', NewsStatus::Published);
    }
}
