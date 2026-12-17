<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Mail\PlayerVerifiedMail;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use App\Services\Concerns\EnforcesMembershipRules;
use App\Services\TruztCube\NameMatcher;
use App\Services\TruztCube\NinIdentity;
use App\Services\TruztCube\NinLookupException;
use App\Services\TruztCube\TruztCubeClient;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PlayerService
{
    use EnforcesMembershipRules;

    public function __construct(
        private readonly FileStorageService $files,
        private readonly TransferWindowService $transferWindows,
        private readonly TruztCubeClient $truztCube,
    ) {}

    /**
     * Create (or claim) the Player profile for a newly registered player
     * account. Runs inside AuthService::register()'s transaction.
     *
     * A club may already have added this person as a member — by email —
     * before they ever registered for themselves (ClubService::addMember
     * creates a Player with no user_id). Self-registering then CLAIMS that
     * row (attaches user_id, fills in whatever the club didn't have) rather
     * than creating a second, duplicate Player — otherwise the person would
     * show up twice, once under the club's roster and once as an orphaned
     * self-registration with none of their membership history.
     *
     * @param  array<string, mixed>  $data  validated RegisterRequest data
     *
     * @throws \InvalidArgumentException
     */
    public function createForUser(User $user, array $data): Player
    {
        $existing = ($data['email'] ?? null)
            ? Player::whereNull('user_id')->where('email', $data['email'])->first()
            : null;

        if ($existing) {
            $existing->forceFill([
                'user_id' => $user->id,
                'phone' => $existing->phone ?? $data['phone'] ?? null,
                'gender' => $existing->gender ?? $data['gender'] ?? null,
                'date_of_birth' => $existing->date_of_birth ?? $data['date_of_birth'] ?? null,
                'nin' => $existing->nin ?? $data['nin'] ?? null,
                'category' => $existing->category ?? $data['category'] ?? null,
            ]);

            // Same "fill the blank, don't overwrite" rule as the fields above:
            // a passport the club already captured stays put.
            if (! $existing->photo_path && isset($data['photo'])) {
                $existing->photo_path = $this->files->storePublic($data['photo'], "players/{$existing->id}");
            }

            $existing->save();

            Log::info("Player claimed by new account: player {$existing->id}, user {$user->id}");

            return $existing;
        }

        $player = Player::create([
            'user_id' => $user->id,
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'nin' => $data['nin'] ?? null,
            'category' => $data['category'] ?? null,
            'status' => 'pending',
        ]);

        // Optional passport photo, uploaded with the same multipart request
        // that created the account. The folder needs the player's id, so this
        // is a second write rather than part of the create() above.
        if (isset($data['photo'])) {
            $player->photo_path = $this->files->storePublic($data['photo'], "players/{$player->id}");
            $player->save();
        }

        Log::info("Player created: {$player->id} for user {$user->id}");

        return $player;
    }

    /**
     * Super Admin editing the login account linked to a Player — email,
     * phone, and/or password. If the Player has no account yet (uploaded
     * but never given one — shouldn't happen once PlayerImportService
     * always creates one, but covers any older/orphaned row), one is
     * created here instead, following the same shape as an imported
     * player's auto-created account.
     *
     * @param  array<string, mixed>  $data  validated UpdatePlayerAccountRequest data
     */
    public function updateAccount(Player $player, array $data): Player
    {
        $user = $player->user;

        if (! $user) {
            $user = User::create([
                'name' => $data['name'] ?? $player->name,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? $player->phone,
                'password' => Hash::make($data['password'] ?? $player->phone ?? Str::random(32)),
                'status' => 'active',
                'must_change_password' => ! isset($data['password']),
            ]);
            $user->assignRole(Role::Player->value);
            $player->forceFill(['user_id' => $user->id])->save();

            return $player->fresh('user');
        }

        $user->fill(array_filter([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
        ], fn ($value) => $value !== null));

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
            $user->must_change_password = false;
        }

        $user->save();

        Log::info("Player account updated by admin: player {$player->id}, user {$user->id}");

        return $player->fresh('user');
    }

    /**
     * Super Admin / Secretary listing.
     *
     * @param  array{search?: string|null, status?: string|null, category?: string|null, club_id?: int|null, per_page?: int|null}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        return $this->filteredQuery($filters, $user)
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Shared by list(), summary() and exportRows() (same pattern as
     * PaymentService::filteredQuery() / ClubService::filteredQuery()).
     *
     * @param  array{search?: string|null, status?: string|null, category?: string|null, club_id?: int|null, club_state?: string|null}  $filters
     */
    private function filteredQuery(array $filters, User $user): Builder
    {
        return Player::query()
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('player_code', 'like', "%{$search}%"));
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['club_id'] ?? null, fn ($query, int $clubId) => $query->whereHas(
                'memberships',
                fn ($q) => $q->where('club_id', $clubId)->where('status', '!=', MembershipStatus::Rejected),
            ))
            ->when($filters['club_state'] ?? null, fn ($query, string $state) => $query->whereHas(
                'memberships',
                fn ($q) => $q->where('status', '!=', MembershipStatus::Rejected)
                    ->whereHas('club', fn ($c) => $c->where('state', $state)),
            ))
            // A Coordinator only ever sees players with a membership in its
            // own zone — mirrors ClubService::list()'s Coordinator scoping.
            ->when(
                $user->hasRole(Role::Coordinator->value),
                fn ($query) => $query->whereHas(
                    'memberships.club',
                    fn ($q) => $q->whereIn('state', $user->coordinator?->zoneStates() ?? []),
                ),
            );
    }

    /**
     * KPI tiles for Players Management, honoring the same filters as list().
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, active: int, pending: int, suspended: int}
     */
    public function summary(array $filters, User $user): array
    {
        $withStatus = fn (?string $status) => (clone $this->filteredQuery($filters, $user))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'total' => $withStatus(null),
            'active' => $withStatus('active'),
            'pending' => $withStatus('pending'),
            'suspended' => $withStatus('suspended'),
        ];
    }

    /**
     * The same filtered rows as list(), unpaginated, for a CSV export.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Player>
     */
    public function exportRows(array $filters, User $user): Collection
    {
        return $this->filteredQuery($filters, $user)->with('memberships.club')->latest('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdatePlayerRequest data
     */
    public function update(Player $player, array $data): Player
    {
        $oldPhoto = $player->photo_path;
        $newPhoto = null;

        $player->fill(array_filter([
            'name' => $data['name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null,
            'category' => $data['category'] ?? null,
        ], fn ($value) => $value !== null));

        if (array_key_exists('date_of_birth', $data)) {
            $player->date_of_birth = $data['date_of_birth'];
        }

        if (isset($data['photo'])) {
            $player->photo_path = $newPhoto = $this->files->storePublic($data['photo'], "players/{$player->id}");
        }

        $player->save();

        if ($newPhoto) {
            $this->files->deletePublic($oldPhoto);
        }

        Log::info("Player updated: {$player->id}");

        return $player->fresh();
    }

    /**
     * ABCIN (or Technical) confirming who this player actually is — distinct
     * from a club approving their membership. Requires a NIN on file: an
     * imported or club-added player has none until they supply one, so they
     * simply can't be verified until then. Flips status to active and mints
     * the player code, once, on first verification.
     *
     * When TruztCube is configured (it is off by default — see
     * config/services.php), the NIN is checked against NIMC first and a
     * mismatch blocks the whole thing. With it off this behaves exactly as it
     * always did: a NIN on file is the only requirement.
     *
     * @throws \InvalidArgumentException
     */
    public function verify(Player $player, User $verifier): Player
    {
        if (! $player->nin) {
            throw new \InvalidArgumentException('This player has no NIN on file yet — they must add one before they can be verified.');
        }

        $identity = $this->checkNin($player);

        $verified = DB::transaction(function () use ($player, $verifier, $identity) {
            if ($identity) {
                $player->nin_verified_at = now();
                $player->nin_verification_status = $identity->isMock ? 'sandbox' : 'verified';
                $player->nin_verification_data = $identity->toAuditArray();
            }

            $player->status = 'active';
            $player->verified_at = now();
            $player->verified_by = $verifier->id;

            if ($player->player_code === null) {
                $player->player_code = Player::makeCode($player);
            }

            $player->save();

            if ($player->user && $player->user->status === 'suspended') {
                $player->user->forceFill(['status' => 'active'])->save();
            }

            Log::info("Player verified: {$player->id} by {$verifier->id}");

            return $player->fresh();
        });

        // Outside the transaction, failures swallowed: a verified player stays
        // verified even if the mail can't be queued. An imported player often
        // has no email, which is not an error.
        if ($email = $verified->email ?? $verified->user?->email) {
            try {
                Mail::to($email)->queue(new PlayerVerifiedMail($verified));
            } catch (\Throwable $e) {
                Log::warning("Player verification email not queued for player {$verified->id}: {$e->getMessage()}");
            }
        }

        return $verified;
    }

    /**
     * Returns the NIMC identity when the lookup ran, or null when TruztCube
     * is switched off (every existing deployment, and the whole test suite).
     *
     * A failed lookup and a name mismatch both stop verification, but they
     * are recorded differently: `failed` means we never got an answer and the
     * admin should try again, `mismatch` means we did and it was someone
     * else, which is a decision for a human.
     *
     * A sandbox key is let through with a warning rather than treated as a
     * mismatch — its fixture is always "JOHN JAMES DOE", so matching it would
     * block every real player and look like a bug in this code.
     *
     * @throws \InvalidArgumentException
     */
    private function checkNin(Player $player): ?NinIdentity
    {
        if (! $this->truztCube->isEnabled()) {
            return null;
        }

        // Stable per player+NIN, so a double-clicked Verify is not billed twice.
        $idempotencyKey = substr(hash('sha256', "abcin:player:{$player->id}:{$player->nin}"), 0, 40);

        try {
            $identity = $this->truztCube->lookupNin((string) $player->nin, $idempotencyKey);
        } catch (NinLookupException $e) {
            $player->forceFill([
                'nin_verification_status' => 'failed',
                'nin_verification_data' => ['reason' => $e->reason, 'at' => now()->toIso8601String()],
            ])->save();

            throw new \InvalidArgumentException($e->getMessage());
        }

        if ($identity->isMock) {
            Log::warning(
                "TruztCube returned its sandbox identity for player {$player->id} — ".
                'the name check was skipped. Use a live key before trusting this.',
            );

            return $identity;
        }

        if (! NameMatcher::matches($player->name, $identity)) {
            $player->forceFill([
                'nin_verification_status' => 'mismatch',
                'nin_verification_data' => $identity->toAuditArray(),
            ])->save();

            throw new \InvalidArgumentException(sprintf(
                'This NIN belongs to %s, which does not match the name on this profile (%s). '.
                'Correct whichever is wrong before verifying.',
                $identity->fullName(),
                $player->name,
            ));
        }

        return $identity;
    }

    /** Suspending a player also blocks its account's login and revokes its tokens. */
    public function suspend(Player $player): Player
    {
        return DB::transaction(function () use ($player) {
            $player->update(['status' => 'suspended']);

            if ($player->user) {
                if ($player->user->status === 'active') {
                    $player->user->forceFill(['status' => 'suspended'])->save();
                }
                $player->user->tokens()->delete();
            }

            Log::info("Player suspended: {$player->id}");

            return $player->fresh();
        });
    }

    /**
     * A player requesting to join a club — unlike ClubService::addMember
     * (which the club itself calls, and which is approved immediately),
     * this genuinely needs the club's own decision, so it's created
     * pending; only M5's approval/rejection moves it from there.
     *
     * @throws \InvalidArgumentException
     */
    public function requestMembership(Player $player, Club $club, MembershipType $type): Membership
    {
        return DB::transaction(function () use ($player, $club, $type) {
            $this->assertCanJoin($player, $club, $type, $this->transferWindows);

            $membership = $club->memberships()->create([
                'player_id' => $player->id,
                'type' => $type,
                'status' => MembershipStatus::Pending,
            ]);

            Log::info("Membership requested: player {$player->id} to club {$club->id} ({$type->value})");

            return $membership->load('club');
        });
    }
}
