<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NewsStatus;
use App\Models\NewsArticle;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NewsService
{
    public function __construct(private readonly FileStorageService $files) {}

    /** news/{id} — every file belonging to an article lives under here. */
    public static function folder(NewsArticle $article): string
    {
        return 'news/'.$article->id;
    }

    /**
     * Public listing (GET /news) — published only.
     *
     * @param  array{category?: string|null, per_page?: int|null}  $filters
     */
    public function listPublished(array $filters): LengthAwarePaginator
    {
        return NewsArticle::query()
            ->published()
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->latest('published_at')
            ->paginate($filters['per_page'] ?? 12);
    }

    public function findPublishedBySlug(string $slug): ?NewsArticle
    {
        return NewsArticle::query()->published()->where('slug', $slug)->first();
    }

    /**
     * Content Manager listing (GET /admin/news) — every status.
     *
     * @param  array{search?: string|null, status?: string|null, category?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return NewsArticle::query()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreNewsArticleRequest data
     */
    public function create(User $author, array $data): NewsArticle
    {
        return DB::transaction(function () use ($author, $data) {
            $article = NewsArticle::create([
                'author_id' => $author->id,
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['title']),
                'body' => $data['body'],
                'category' => $data['category'] ?? null,
                'status' => NewsStatus::Draft,
            ]);

            if (isset($data['cover_image'])) {
                $article->forceFill([
                    'cover_image_path' => $this->files->storePublic($data['cover_image'], self::folder($article)),
                ])->save();
            }

            Log::info("News article created: {$article->id} by user {$author->id}");

            return $article;
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateNewsArticleRequest data
     */
    public function update(NewsArticle $article, array $data): NewsArticle
    {
        $oldCover = $article->cover_image_path;
        $newCover = null;

        $article->fill(array_filter([
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? null,
        ], fn ($value) => $value !== null));

        if (array_key_exists('category', $data)) {
            $article->category = $data['category'];
        }

        if (isset($data['cover_image'])) {
            $article->cover_image_path = $newCover = $this->files->storePublic($data['cover_image'], self::folder($article));
        }

        $article->save();

        if ($newCover !== null) {
            $this->files->deletePublic($oldCover);
        }

        Log::info("News article updated: {$article->id}");

        return $article->fresh();
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function publish(NewsArticle $article): NewsArticle
    {
        if ($article->status === NewsStatus::Published) {
            throw new \InvalidArgumentException('This article is already published.');
        }

        DB::transaction(fn () => $article->update([
            'status' => NewsStatus::Published,
            'published_at' => now(),
        ]));

        Log::info("News article published: {$article->id}");

        return $article->fresh();
    }

    /** Pull a published article back to draft (e.g. to fix a mistake). */
    public function unpublish(NewsArticle $article): NewsArticle
    {
        $article->update(['status' => NewsStatus::Draft]);

        Log::info("News article unpublished: {$article->id}");

        return $article->fresh();
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $suffix = 1;

        while (NewsArticle::where('slug', $slug)->exists()) {
            $slug = "{$base}-".++$suffix;
        }

        return $slug;
    }
}
