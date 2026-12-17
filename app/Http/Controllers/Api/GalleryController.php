<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderGalleryImagesRequest;
use App\Http\Requests\StoreGalleryBatchRequest;
use App\Http\Requests\StoreGalleryImageRequest;
use App\Http\Requests\UpdateGalleryImageRequest;
use App\Http\Resources\GalleryImageResource;
use App\Models\GalleryImage;
use App\Services\GalleryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The photo gallery: GET /gallery is public and published-only (it feeds
 * both the gallery page and the landing page's gallery strip);
 * admin/gallery/* is the Content Manager's full CRUD, gated by
 * GalleryImagePolicy::manage.
 */
class GalleryController extends Controller
{
    public function __construct(private readonly GalleryService $gallery) {}

    /** GET /gallery?collection=&limit= — public, published only. */
    public function index(Request $request): JsonResponse
    {
        $images = $this->gallery->listPublished([
            'collection' => $request->query('collection'),
            'limit' => $request->integer('limit') ?: null,
        ]);

        return $this->ok(GalleryImageResource::collection($images));
    }

    /** GET /admin/gallery?collection=&page= — Content Manager / Super Admin, every status. */
    public function adminIndex(Request $request): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        $images = $this->gallery->list([
            'collection' => $request->query('collection'),
            'per_page' => $request->integer('per_page', 30),
        ]);

        return $this->paginated($images, GalleryImageResource::collection($images->items()));
    }

    /** POST /admin/gallery (multipart) */
    public function store(StoreGalleryImageRequest $request): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        return $this->created(
            new GalleryImageResource($this->gallery->create($request->validated())),
            'Photo uploaded.',
        );
    }

    /** POST /admin/gallery/batch (multipart) — several photos in one request. */
    public function storeBatch(StoreGalleryBatchRequest $request): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        $data = $request->validated();
        $images = $data['images'];
        unset($data['images']);

        $created = $this->gallery->createMany($images, $data);

        return $this->created(
            GalleryImageResource::collection($created),
            $created->count() === 1 ? 'Photo uploaded.' : $created->count().' photos uploaded.',
        );
    }

    /** POST /admin/gallery/{galleryImage} with _method=PATCH when replacing the file */
    public function update(UpdateGalleryImageRequest $request, GalleryImage $galleryImage): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        return $this->ok(
            new GalleryImageResource($this->gallery->update($galleryImage, $request->validated())),
            'Photo updated.',
        );
    }

    /** DELETE /admin/gallery/{galleryImage} */
    public function destroy(GalleryImage $galleryImage): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        $this->gallery->delete($galleryImage);

        return $this->ok(null, 'Photo deleted.');
    }

    /** POST /admin/gallery/{galleryImage}/publish */
    public function publish(GalleryImage $galleryImage): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        return $this->ok(new GalleryImageResource($this->gallery->publish($galleryImage)), 'Photo published.');
    }

    /** POST /admin/gallery/{galleryImage}/unpublish */
    public function unpublish(GalleryImage $galleryImage): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        return $this->ok(new GalleryImageResource($this->gallery->unpublish($galleryImage)), 'Photo unpublished.');
    }

    /** PATCH /admin/gallery/reorder */
    public function reorder(ReorderGalleryImagesRequest $request): JsonResponse
    {
        Gate::authorize('manage', GalleryImage::class);

        $this->gallery->reorder($request->validated('ordered_ids'));

        return $this->ok(null, 'Order saved.');
    }
}
