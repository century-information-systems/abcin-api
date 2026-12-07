<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TransferWindow;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

/**
 * A player's FIRST club is never a "transfer" — joining is always allowed.
 * These windows only gate changing or adding to an existing primary club
 * (see PlayerService::requestMembership()'s call to assertTransferAllowed()).
 */
class TransferWindowService
{
    public function isOpen(): bool
    {
        return $this->current() !== null;
    }

    public function current(): ?TransferWindow
    {
        return TransferWindow::query()
            ->where('opens_at', '<=', now())
            ->where('closes_at', '>=', now())
            ->latest('closes_at')
            ->first();
    }

    public function next(): ?TransferWindow
    {
        return TransferWindow::query()
            ->where('opens_at', '>', now())
            ->oldest('opens_at')
            ->first();
    }

    /**
     * @param  array{per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return TransferWindow::query()
            ->latest('opens_at')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array{name: string, opens_at: string, closes_at: string}  $data
     */
    public function create(array $data, User $creator): TransferWindow
    {
        $window = TransferWindow::create([
            'name' => $data['name'],
            'opens_at' => $data['opens_at'],
            'closes_at' => $data['closes_at'],
            'created_by' => $creator->id,
        ]);

        Log::info("Transfer window created: {$window->id} ({$window->name})");

        return $window;
    }

    public function delete(TransferWindow $window): void
    {
        $window->delete();

        Log::info("Transfer window deleted: {$window->id}");
    }
}
