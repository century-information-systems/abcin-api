<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\CoordinatorMessageMail;
use App\Models\Coordinator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CoordinatorService
{
    /**
     * @param  array{zone?: string|null, state?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return Coordinator::query()
            ->when($filters['zone'] ?? null, fn ($query, $zone) => $query->where('zone', $zone))
            ->when($filters['state'] ?? null, fn ($query, $state) => $query->where('state', $state))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Coordinator
    {
        $coordinator = Coordinator::create($data);

        Log::info("Coordinator added: {$coordinator->id}");

        return $coordinator;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Coordinator $coordinator, array $data): Coordinator
    {
        $coordinator->update($data);

        Log::info("Coordinator updated: {$coordinator->id}");

        return $coordinator->fresh();
    }

    public function delete(Coordinator $coordinator): void
    {
        $coordinator->delete();

        Log::info("Coordinator deleted: {$coordinator->id}");
    }

    public function sendMessage(Coordinator $coordinator, string $subject, string $body): void
    {
        Mail::to($coordinator->email)->queue(new CoordinatorMessageMail($coordinator, $subject, $body));

        Log::info("Message queued to coordinator {$coordinator->id}");
    }
}
