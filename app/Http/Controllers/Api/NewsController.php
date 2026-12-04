<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListNewsArticlesRequest;
use App\Http\Requests\StoreNewsArticleRequest;
use App\Http\Requests\UpdateNewsArticleRequest;
use App\Http\Resources\NewsArticleResource;
use App\Models\NewsArticle;
use App\Services\NewsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * M8 — News / Content. Public read endpoints (index/show) are published-only
 * and carry no auth; admin/* endpoints are Content Manager's full CRUD,
 * gated by NewsArticlePolicy::manage.
 */
class NewsController extends Controller
{
    public function __construct(private readonly NewsService $newsService) {}

    /** GET /news — public, published only. */
    public function index(Request $request): JsonResponse
    {
        $articles = $this->newsService->listPublished($request->only(['category', 'per_page']));

        return $this->paginated($articles, NewsArticleResource::collection($articles->items()));
    }

    /** GET /news/{slug} — public, published only. */
    public function show(string $slug): JsonResponse
    {
        $article = $this->newsService->findPublishedBySlug($slug);

        if ($article === null) {
            return $this->notFound('Article not found.');
        }

        return $this->ok(new NewsArticleResource($article->load('author')));
    }

    /** GET /admin/news — Content Manager / Super Admin, every status. */
    public function adminIndex(ListNewsArticlesRequest $request): JsonResponse
    {
        Gate::authorize('manage', NewsArticle::class);

        $articles = $this->newsService->list($request->validated());

        return $this->paginated($articles, NewsArticleResource::collection($articles->items()));
    }

    /** GET /admin/news/{news} */
    public function adminShow(NewsArticle $news): JsonResponse
    {
        Gate::authorize('manage', $news);

        return $this->ok(new NewsArticleResource($news->load('author')));
    }

    /** POST /admin/news */
    public function store(StoreNewsArticleRequest $request): JsonResponse
    {
        Gate::authorize('manage', NewsArticle::class);

        $article = $this->newsService->create($request->user(), $request->validated());

        return $this->created(new NewsArticleResource($article), 'Article created.');
    }

    /** PATCH /admin/news/{news} (or POST with _method=PATCH when uploading a cover image) */
    public function update(UpdateNewsArticleRequest $request, NewsArticle $news): JsonResponse
    {
        Gate::authorize('manage', $news);

        return $this->ok(new NewsArticleResource($this->newsService->update($news, $request->validated())), 'Article updated.');
    }

    /** DELETE /admin/news/{news} */
    public function destroy(NewsArticle $news): JsonResponse
    {
        Gate::authorize('manage', $news);

        $news->delete();

        return $this->ok(message: 'Article deleted.');
    }

    /** POST /admin/news/{news}/publish */
    public function publish(NewsArticle $news): JsonResponse
    {
        Gate::authorize('manage', $news);

        return $this->ok(new NewsArticleResource($this->newsService->publish($news)), 'Article published.');
    }

    /** POST /admin/news/{news}/unpublish */
    public function unpublish(NewsArticle $news): JsonResponse
    {
        Gate::authorize('manage', $news);

        return $this->ok(new NewsArticleResource($this->newsService->unpublish($news)), 'Article unpublished.');
    }
}
