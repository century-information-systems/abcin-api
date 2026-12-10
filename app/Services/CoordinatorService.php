<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Mail\CoordinatorMessageMail;
use App\Models\Coordinator;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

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

    /**
     * Turns a bio-only coordinator listing into a real, zone-scoped login.
     * Reuses a User already on this email (e.g. a coordinator who first
     * registered as something else) rather than creating a second account
     * for the same person. The initial password is the coordinator's own
     * phone number — same convention PlayerImportService uses for an
     * imported player — with must_change_password forcing a real one on
     * first login. A coordinator with no phone on file gets a random
     * one-time password instead, returned here so the admin assigning the
     * login can relay it (there's no other channel to deliver it through).
     *
     * @return array{user: User, temporary_password: string|null} temporary_password is null when the phone-as-password convention applied
     *
     * @throws \InvalidArgumentException if this coordinator already has a login
     */
    public function assignLogin(Coordinator $coordinator): array
    {
        if ($coordinator->user_id !== null) {
            throw new \InvalidArgumentException('This coordinator already has a login.');
        }

        return DB::transaction(function () use ($coordinator) {
            $user = User::where('email', $coordinator->email)->first();
            $generatedPassword = null;

            if (! $user) {
                $generatedPassword = $coordinator->phone ?: Str::random(10);

                $user = User::create([
                    'name' => $coordinator->name,
                    'email' => $coordinator->email,
                    'phone' => $coordinator->phone,
                    'password' => Hash::make($generatedPassword),
                    'status' => 'active',
                    'must_change_password' => true,
                ]);
            }

            $user->syncRoles([Role::Coordinator->value]);
            $coordinator->forceFill(['user_id' => $user->id])->save();

            Log::info("Coordinator {$coordinator->id} assigned login user {$user->id}");

            return [
                'user' => $user,
                'temporary_password' => $coordinator->phone ? null : $generatedPassword,
            ];
        });
    }
}
