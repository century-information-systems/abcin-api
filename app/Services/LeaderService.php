<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Leader;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LeaderService
{
    public function __construct(private readonly FileStorageService $files) {}

    /** leaders/{id} — every file belonging to a leader lives under here. */
    public static function folder(Leader $leader): string
    {
        return 'leaders/'.$leader->id;
    }

    /**
     * Public listing (GET /leaders) — published only, ordered for display:
     * past chairmen by most recent term first, everyone else by sort_order.
     *
     * @param  array{group?: string|null}  $filters
     * @return Collection<int, Leader>
     */
    public function listPublished(array $filters): Collection
    {
        return Leader::query()
            ->published()
            ->when($filters['group'] ?? null, fn ($query, string $group) => $query->where('group', $group))
            ->orderBy('sort_order')
            ->orderByDesc('term_start')
            ->get();
    }

    /**
     * Content Manager listing (GET /admin/leaders) — every status.
     *
     * @param  array{group?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return Leader::query()
            ->when($filters['group'] ?? null, fn ($query, string $group) => $query->where('group', $group))
            ->orderBy('sort_order')
            ->paginate($filters['per_page'] ?? 20);
    }

    /**
     * @param  array<string, mixed>  $data  validated StoreLeaderRequest data
     */
    public function create(array $data): Leader
    {
        $leader = Leader::create([
            'name' => $data['name'],
            'group' => $data['group'],
            'position' => $data['position'] ?? null,
            'bio' => $data['bio'] ?? null,
            'term_start' => $data['term_start'] ?? null,
            'term_end' => $data['term_end'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_published' => false, // always created as a draft
        ]);

        if (isset($data['photo'])) {
            $leader->forceFill([
                'photo_path' => $this->files->storePublic($data['photo'], self::folder($leader)),
            ])->save();
        }

        Log::info("Leader added: {$leader->id} ({$leader->group->value})");

        return $leader;
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateLeaderRequest data
     */
    public function update(Leader $leader, array $data): Leader
    {
        $oldPhoto = $leader->photo_path;
        $newPhoto = null;

        $leader->fill(array_intersect_key($data, array_flip(['name', 'group', 'position', 'bio', 'term_start', 'term_end', 'sort_order'])));

        if (isset($data['photo'])) {
            $leader->photo_path = $newPhoto = $this->files->storePublic($data['photo'], self::folder($leader));
        }

        $leader->save();

        if ($newPhoto !== null) {
            $this->files->deletePublic($oldPhoto);
        }

        Log::info("Leader updated: {$leader->id}");

        return $leader->fresh();
    }

    public function publish(Leader $leader): Leader
    {
        DB::transaction(fn () => $leader->update(['is_published' => true]));

        Log::info("Leader published: {$leader->id}");

        return $leader->fresh();
    }

    public function unpublish(Leader $leader): Leader
    {
        $leader->update(['is_published' => false]);

        Log::info("Leader unpublished: {$leader->id}");

        return $leader->fresh();
    }

    public function delete(Leader $leader): void
    {
        $leader->delete();

        Log::info("Leader deleted: {$leader->id}");
    }

    /**
     * Bulk re-order within one group — the whole point of keeping
     * sort_order explicit rather than inferring it from term dates.
     *
     * @param  list<int>  $orderedIds  leader ids, in their new display order
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $position => $id) {
                Leader::whereKey($id)->update(['sort_order' => $position]);
            }
        });

        Log::info('Leaders reordered: '.implode(',', $orderedIds));
    }
}
