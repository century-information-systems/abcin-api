<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GalleryImage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The public gallery and the Content Manager's own manager both read
 * through here. Files live on the public disk under gallery/{id}/, one
 * folder per photo, the same house pattern as leaders/news covers.
 */
class GalleryService
{
    public function __construct(private readonly FileStorageService $files) {}

    public static function folder(GalleryImage $image): string
    {
        return 'gallery/'.$image->id;
    }

    /**
     * @param  array{collection?: string|null, limit?: int|null}  $filters
     * @return Collection<int, GalleryImage>
     */
    public function listPublished(array $filters): Collection
    {
        return GalleryImage::query()
            ->published()
            ->when($filters['collection'] ?? null, fn ($query, string $collection) => $query->where('collection', $collection))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->limit($filters['limit'] ?? 200)
            ->get();
    }

    /**
     * @param  array{collection?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return GalleryImage::query()
            ->when($filters['collection'] ?? null, fn ($query, string $collection) => $query->where('collection', $collection))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 30);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreGalleryImageRequest data
     */
    public function create(array $data): GalleryImage
    {
        $image = GalleryImage::create([
            'image_path' => '', // filled below, once the row (and folder) has an id
            'alt' => $data['alt'],
            'caption' => $data['caption'] ?? null,
            'event' => $data['event'] ?? null,
            'year' => $data['year'] ?? null,
            'collection' => $data['collection'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_published' => false, // published deliberately, same as news/leaders
        ]);

        $image->forceFill([
            'image_path' => $this->files->storePublic($data['image'], self::folder($image)),
        ])->save();

        Log::info("Gallery image added: {$image->id}");

        return $image;
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateGalleryImageRequest data
     */
    public function update(GalleryImage $image, array $data): GalleryImage
    {
        $oldPath = $image->image_path;
        $newPath = null;

        $image->fill(array_intersect_key($data, array_flip(['alt', 'caption', 'event', 'year', 'collection', 'sort_order'])));

        if (isset($data['image'])) {
            $image->image_path = $newPath = $this->files->storePublic($data['image'], self::folder($image));
        }

        $image->save();

        if ($newPath !== null) {
            $this->files->deletePublic($oldPath);
        }

        Log::info("Gallery image updated: {$image->id}");

        return $image->fresh();
    }

    public function publish(GalleryImage $image): GalleryImage
    {
        $image->update(['is_published' => true]);

        return $image->fresh();
    }

    public function unpublish(GalleryImage $image): GalleryImage
    {
        $image->update(['is_published' => false]);

        return $image->fresh();
    }

    public function delete(GalleryImage $image): void
    {
        $this->files->deletePublic($image->image_path);
        $image->delete();

        Log::info("Gallery image deleted: {$image->id}");
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $position => $id) {
                GalleryImage::whereKey($id)->update(['sort_order' => $position]);
            }
        });
    }
}
