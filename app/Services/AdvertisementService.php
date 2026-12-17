<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AdPlacement;
use App\Http\Resources\PublicAdvertisementResource;
use App\Models\Advertisement;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Paid adverts: the admin CRUD and the public "what is live right now"
 * read. Files live on the public disk under advertisements/{id}/, one
 * folder per advert (same house pattern as the gallery).
 */
class AdvertisementService
{
    public const PUBLIC_CACHE_KEY = 'advertisements.public';

    /** The public list is cached; this is how stale a start/end can be. */
    private const PUBLIC_CACHE_SECONDS = 300;

    public function __construct(
        private readonly FileStorageService $files,
        private readonly AuditTrail $audit,
    ) {}

    public static function folder(Advertisement $advertisement): string
    {
        return 'advertisements/'.$advertisement->id;
    }

    /**
     * Live adverts grouped by placement, every placement present (empty
     * array when nothing is live), highest priority first, capped per the
     * placement's own limit.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function livePlacements(): array
    {
        return Cache::remember(self::PUBLIC_CACHE_KEY, self::PUBLIC_CACHE_SECONDS, function (): array {
            $live = Advertisement::query()
                ->live()
                ->orderByDesc('priority')
                ->orderByDesc('id')
                ->get();

            $grouped = [];

            foreach (AdPlacement::cases() as $placement) {
                $items = $live->where('placement', $placement)->values();

                if ($placement->maxLive() !== null) {
                    $items = $items->take($placement->maxLive());
                }

                $grouped[$placement->value] = PublicAdvertisementResource::collection($items)->resolve();
            }

            return $grouped;
        });
    }

    /**
     * @param  array{placement?: string|null, status?: string|null, search?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Advertisement::query()
            ->when($filters['placement'] ?? null, fn ($query, string $placement) => $query->where('placement', $placement))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->withStatus($status))
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search) {
                $inner->where('title', 'like', "%{$search}%")->orWhere('advertiser', 'like', "%{$search}%");
            }))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreAdvertisementRequest data
     */
    public function create(array $data): Advertisement
    {
        $advertisement = Advertisement::create([
            'title' => $data['title'],
            'advertiser' => $data['advertiser'],
            'placement' => $data['placement'],
            'image_path' => '', // filled below, once the row (and folder) has an id
            'alt_text' => $data['alt_text'],
            'link_url' => $data['link_url'] ?? null,
            'starts_at' => self::startOfDay($data['starts_on']),
            'ends_at' => self::endOfDay($data['ends_on']),
            'priority' => $data['priority'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
            'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        $advertisement->forceFill([
            'image_path' => $this->files->storePublic($data['image'], self::folder($advertisement)),
            'mobile_image_path' => $this->storeOptional($data['mobile_image'] ?? null, $advertisement),
        ])->save();

        $this->afterWrite('advertisement.created', $advertisement, 'created');

        return $advertisement;
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateAdvertisementRequest data
     */
    public function update(Advertisement $advertisement, array $data): Advertisement
    {
        $oldImage = $advertisement->image_path;
        $oldMobile = $advertisement->mobile_image_path;

        $advertisement->fill(array_intersect_key($data, array_flip([
            'title', 'advertiser', 'placement', 'alt_text', 'link_url', 'priority', 'is_active', 'notes',
        ])));

        if (isset($data['starts_on'])) {
            $advertisement->starts_at = self::startOfDay($data['starts_on']);
        }

        if (isset($data['ends_on'])) {
            $advertisement->ends_at = self::endOfDay($data['ends_on']);
        }

        $staleFiles = [];

        if (isset($data['image'])) {
            $advertisement->image_path = $this->files->storePublic($data['image'], self::folder($advertisement));
            $staleFiles[] = $oldImage;
        }

        if (isset($data['mobile_image'])) {
            $advertisement->mobile_image_path = $this->files->storePublic($data['mobile_image'], self::folder($advertisement));
            $staleFiles[] = $oldMobile;
        } elseif (! $advertisement->placement->requiresMobile() && $oldMobile !== null) {
            // Moved to a placement that has no mobile variant.
            $advertisement->mobile_image_path = null;
            $staleFiles[] = $oldMobile;
        }

        $advertisement->save();

        foreach ($staleFiles as $path) {
            $this->files->deletePublic($path);
        }

        $this->afterWrite('advertisement.updated', $advertisement, 'updated');

        return $advertisement->fresh();
    }

    public function pause(Advertisement $advertisement): Advertisement
    {
        $advertisement->update(['is_active' => false]);
        $this->afterWrite('advertisement.paused', $advertisement, 'paused');

        return $advertisement->fresh();
    }

    public function resume(Advertisement $advertisement): Advertisement
    {
        $advertisement->update(['is_active' => true]);
        $this->afterWrite('advertisement.resumed', $advertisement, 'resumed');

        return $advertisement->fresh();
    }

    public function delete(Advertisement $advertisement): void
    {
        $this->files->deletePublic($advertisement->image_path);
        $this->files->deletePublic($advertisement->mobile_image_path);
        $advertisement->delete();

        $this->afterWrite('advertisement.deleted', $advertisement, 'deleted');
    }

    /** 00:00 Lagos time on the given day, as a UTC instant. */
    public static function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, Advertisement::TIMEZONE)->startOfDay()->utc();
    }

    /** 23:59:59 Lagos time on the given day, as a UTC instant. */
    public static function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, Advertisement::TIMEZONE)->endOfDay()->utc();
    }

    private function storeOptional(?UploadedFile $file, Advertisement $advertisement): ?string
    {
        return $file === null ? null : $this->files->storePublic($file, self::folder($advertisement));
    }

    private function afterWrite(string $action, Advertisement $advertisement, string $verb): void
    {
        Cache::forget(self::PUBLIC_CACHE_KEY);

        $this->audit->record($action, 'advertisement', $advertisement->id, "Advert \"{$advertisement->title}\" {$verb}", [
            'advertiser' => $advertisement->advertiser,
            'placement' => $advertisement->placement->value,
        ]);

        Log::info("Advertisement {$verb}: {$advertisement->id}");
    }
}
