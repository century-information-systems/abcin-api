<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\OfficialRole;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Mail\ClubApprovedMail;
use App\Models\Club;
use App\Models\ClubOfficial;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use App\Rules\NigerianPhone;
use App\Services\Concerns\EnforcesMembershipRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class ClubService
{
    use EnforcesMembershipRules;

    /**
     * Club whose folder was written to by the current registration, so it can
     * be removed if the surrounding transaction rolls back
     * (see discardStoredFiles()).
     */
    private ?int $pendingClubId = null;

    public function __construct(
        private readonly FileStorageService $files,
        private readonly PaymentService $paymentService,
        private readonly TransferWindowService $transferWindows,
    ) {}

    /**
     * Create the club, its chairman and any extra officials for a newly
     * registered Club account. Runs inside AuthService::register()'s
     * transaction — call discardStoredFiles() if that transaction fails.
     *
     * @param  array<string, mixed>  $data  validated RegisterRequest data
     */
    public function createForUser(User $user, array $data): Club
    {
        $club = isset($data['existing_club_id'])
            ? $this->claimExisting((int) $data['existing_club_id'], $user, $data)
            : Club::create([
                'user_id' => $user->id,
                'name' => $data['club_name'],
                'address' => $data['club_address'],
                'state' => $data['club_state'] ?? null,
                'chairman_name' => $data['chairman_name'],
                'registration_date' => now()->toDateString(),
                'status' => ClubStatus::Pending,
            ]);

        // Files go in the club's own folder, so they're stored once the id exists.
        $this->pendingClubId = $club->id;
        $folder = self::folder($club);

        $club->forceFill([
            'logo_path' => $this->storeIfPresent($data['logo'] ?? null, $folder, public: true),
            'cac_document_path' => $this->storeIfPresent($data['cac_document'] ?? null, $folder),
        ])->save();

        $club->officials()->create([
            'name' => $data['chairman_name'],
            'role' => OfficialRole::Chairman,
            'phone' => $data['chairman_phone'] ?? null,
            'address' => $data['chairman_address'] ?? null,
            'id_document_path' => $this->storeIfPresent($data['chairman_id_document'] ?? null, $folder.'/officials'),
        ]);

        foreach ($data['officials'] ?? [] as $official) {
            $club->officials()->create([
                'name' => $official['name'],
                'role' => $official['role'],
                'phone' => $official['phone'] ?? null,
                'address' => $official['address'] ?? null,
                'id_document_path' => $this->storeIfPresent($official['id_document'] ?? null, $folder.'/officials'),
            ]);
        }

        Log::info("Club created: {$club->id} for user {$user->id}");

        return $club;
    }

    /**
     * Attaches a new account to an imported-but-unclaimed club instead of
     * creating a second, duplicate record for the same real-world club.
     * Re-checks `user_id IS NULL` here (not just in RegisterRequest) so a
     * second registration racing against the first still fails cleanly
     * rather than both succeeding against the same row.
     *
     * @param  array<string, mixed>  $data  validated RegisterRequest data
     */
    private function claimExisting(int $clubId, User $user, array $data): Club
    {
        $club = Club::whereNull('user_id')->find($clubId);

        if (! $club) {
            throw new \InvalidArgumentException('That club has already been claimed by another account.');
        }

        $club->update([
            'user_id' => $user->id,
            'name' => $data['club_name'] ?? $club->name,
            'address' => $data['club_address'],
            'state' => $data['club_state'] ?? $club->state,
            'chairman_name' => $data['chairman_name'],
            'registration_date' => now()->toDateString(),
            'status' => ClubStatus::Pending,
        ]);

        return $club;
    }

    /**
     * An admin filling in a paper-registry club's details and creating its
     * login on its behalf (ClubPolicy::registerOnBehalf) — the account is
     * active immediately, no OTP, since the admin is vouching for the
     * contact details in the same request. Reuses createForUser()'s
     * existing_club_id branch so the club gets exactly the same
     * logo/CAC/officials handling as a self-service claim.
     *
     * The login is the chairman's own phone number, the same contact
     * already being recorded for them — password starts out as that same
     * phone number (hashed) and `must_change_password` forces a real one on
     * first sign-in, same pattern as an imported player's account.
     *
     * @param  array<string, mixed>  $data  validated RegisterExistingClubRequest data
     */
    public function registerExisting(Club $club, array $data): Club
    {
        if ($club->user_id !== null) {
            throw new \InvalidArgumentException('That club has already been claimed by another account.');
        }

        try {
            return DB::transaction(function () use ($club, $data) {
                $user = User::create([
                    'name' => $data['chairman_name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['chairman_phone'],
                    // Hashed in local 0-prefixed form, not the stored +234
                    // login form — that's the form a person actually types
                    // when told "your password is your phone number".
                    'password' => Hash::make(NigerianPhone::toLocal($data['chairman_phone'])),
                    'status' => 'active',
                    'must_change_password' => true,
                ]);
                $user->assignRole(Role::Club->value);

                return $this->createForUser($user, [...$data, 'existing_club_id' => $club->id]);
            });
        } catch (\Throwable $e) {
            $this->discardStoredFiles();

            throw $e;
        }
    }

    /** Delete the folder of a club whose registration rolled back. */
    public function discardStoredFiles(): void
    {
        if ($this->pendingClubId !== null) {
            $folder = 'clubs/'.$this->pendingClubId;
            Storage::disk(FileStorageService::PUBLIC_DISK)->deleteDirectory($folder);
            Storage::disk(FileStorageService::PRIVATE_DISK)->deleteDirectory($folder);
            $this->pendingClubId = null;
        }
    }

    /** clubs/{id} — every file belonging to a club lives under here. */
    public static function folder(Club $club): string
    {
        return 'clubs/'.$club->id;
    }

    /**
     * Shared by list(), summary() and exportRows() so the three views can
     * never disagree about which rows they represent (same pattern as
     * PaymentService::filteredQuery()).
     *
     * @param  array{search?: string|null, status?: string|null, state?: string|null, is_existing?: bool|string|null}  $filters
     */
    private function filteredQuery(array $filters, User $user): Builder
    {
        return Club::query()
            ->withCount(['memberships as members_count' => fn ($q) => $q->where('status', '!=', MembershipStatus::Rejected)])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('club_code', 'like', "%{$search}%"));
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['state'] ?? null, fn ($query, string $state) => $query->where('state', $state))
            ->when(
                array_key_exists('is_existing', $filters) && $filters['is_existing'] !== null,
                fn ($query) => $query->where('is_existing', filter_var($filters['is_existing'], FILTER_VALIDATE_BOOLEAN)),
            )
            // A Coordinator only ever sees its own zone's clubs, regardless
            // of other filters — same "never trust the caller" rule the
            // Club role's own scoping follows elsewhere in this service.
            ->when(
                $user->hasRole(Role::Coordinator->value),
                fn ($query) => $query->whereIn('state', $user->coordinator?->zoneStates() ?? []),
            );
    }

    /**
     * Super Admin / Secretary listing.
     *
     * @param  array{search?: string|null, status?: string|null, state?: string|null, per_page?: int|null}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        return $this->filteredQuery($filters, $user)
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * KPI tiles for Clubs Management, honoring the same filters as list()
     * so "pending clubs" reflects whatever's currently filtered/searched.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, active: int, pending: int, suspended: int, missing_state: int}
     */
    public function summary(array $filters, User $user): array
    {
        $withStatus = fn (?string $status) => (clone $this->filteredQuery($filters, $user))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->count();

        return [
            'total' => $withStatus(null),
            'active' => $withStatus(ClubStatus::Active->value),
            'pending' => $withStatus(ClubStatus::Pending->value),
            'suspended' => $withStatus(ClubStatus::Suspended->value),
            'missing_state' => (clone $this->filteredQuery($filters, $user))->whereNull('state')->count(),
        ];
    }

    /**
     * The same filtered rows as list(), unpaginated, for a CSV export.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Club>
     */
    public function exportRows(array $filters, User $user): Collection
    {
        return $this->filteredQuery($filters, $user)->latest('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateClubRequest data
     */
    /**
     * Confirms an imported club's state — basic directory data, not a
     * privileged edit, so this is allowed even while the club is read-only
     * (ClubPolicy::update's good-standing gate would otherwise block it: an
     * imported club owes its renewal the moment it's created — see
     * PaymentService::renewalDueDate — so it would be read-only on literally
     * every first login, and could never get past the onboarding prompt).
     */
    public function completeProfile(Club $club, string $state): Club
    {
        $club->update(['state' => $state]);

        Log::info("Club profile completed: {$club->id}, state set to {$state}");

        return $club->fresh();
    }

    public function update(Club $club, array $data): Club
    {
        $newFiles = [];
        $oldLogo = $club->logo_path;
        $oldCac = $club->cac_document_path;

        try {
            DB::transaction(function () use ($club, $data, &$newFiles) {
                $club->fill(array_filter([
                    'name' => $data['name'] ?? null,
                    'address' => $data['address'] ?? null,
                    'chairman_name' => $data['chairman_name'] ?? null,
                    // M7 — the club's own due for its players; 0 (not
                    // omitted) means "dues off", so this must survive the filter.
                    'dues_amount_kobo' => $data['dues_amount_kobo'] ?? null,
                    'dues_cadence' => $data['dues_cadence'] ?? null,
                ], fn ($value) => $value !== null));

                if (array_key_exists('state', $data)) {
                    $club->state = $data['state'];
                }

                if (isset($data['logo'])) {
                    $club->logo_path = $newFiles['logo'] = $this->files->storePublic($data['logo'], self::folder($club));
                }

                if (isset($data['cac_document'])) {
                    $club->cac_document_path = $newFiles['cac'] = $this->files->storePrivate($data['cac_document'], self::folder($club));
                }

                $club->save();

                if (isset($data['chairman_name'])) {
                    $club->chairman()->update(['name' => $data['chairman_name']]);
                }
            });
        } catch (\Throwable $e) {
            $this->files->deletePublic($newFiles['logo'] ?? null);
            $this->files->deletePrivate($newFiles['cac'] ?? null);

            throw $e;
        }

        // Replaced files are only removed once the new ones are committed.
        if (isset($newFiles['logo'])) {
            $this->files->deletePublic($oldLogo);
        }
        if (isset($newFiles['cac'])) {
            $this->files->deletePrivate($oldCac);
        }

        Log::info("Club updated: {$club->id}");

        return $club->fresh(['officials']);
    }

    /**
     * @throws \InvalidArgumentException if a pending club hasn't paid M7's registration fee yet
     */
    public function approve(Club $club): Club
    {
        // Only gate first-time activation — this method also reinstates an
        // already-registered club from `suspended`, which doesn't owe the
        // registration fee again. A brand-new club gets one month of grace
        // before the fee is due, so approval during that window is allowed.
        if (
            $club->status === ClubStatus::Pending
            && ! $this->paymentService->hasPaidRegistration($club)
            && ! $this->paymentService->isWithinFeeGracePeriod($club)
        ) {
            throw new \InvalidArgumentException('The club has not paid its registration fee yet.');
        }

        $approved = DB::transaction(function () use ($club) {
            $club->update(['status' => ClubStatus::Active]);

            // Reinstating a suspended club re-enables its login.
            if ($club->user && $club->user->status === 'suspended') {
                $club->user->forceFill(['status' => 'active'])->save();
            }

            Log::info("Club approved: {$club->id}");

            return $club->fresh();
        });

        $this->notifyApproved($approved, $club->user?->email);

        return $approved;
    }

    /**
     * Outside the transaction, and swallowing its own failures: a club that
     * has been approved stays approved even if the mail can't be queued.
     */
    private function notifyApproved(Club $club, ?string $email): void
    {
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->queue(new ClubApprovedMail($club));
        } catch (\Throwable $e) {
            Log::warning("Club approval email not queued for club {$club->id}: {$e->getMessage()}");
        }
    }

    /** Suspending a club also blocks its account's login and revokes its tokens. */
    public function suspend(Club $club): Club
    {
        return DB::transaction(function () use ($club) {
            $club->update(['status' => ClubStatus::Suspended]);

            if ($club->user) {
                if ($club->user->status === 'active') {
                    $club->user->forceFill(['status' => 'suspended'])->save();
                }
                $club->user->tokens()->delete();
            }

            Log::info("Club suspended: {$club->id}");

            return $club->fresh();
        });
    }

    /**
     * Permanently remove a club, its roster/officials/payments (cascade) and
     * the club's own login account. Files under clubs/{id} are removed by
     * Club::booted()'s deleting hook.
     */
    public function delete(Club $club): void
    {
        $owner = $club->user;
        $label = "{$club->name} ({$club->club_code})";

        DB::transaction(function () use ($club, $owner) {
            $club->delete();

            if ($owner !== null) {
                $owner->tokens()->delete();
                $owner->delete();
            }
        });

        Log::info("Club deleted: {$label}");
    }

    /**
     * Dashboard stat tiles. Active Events / Upcoming Tournaments stay 0 until
     * M10 (tournaments) lands.
     *
     * @return array{total_players: int, active_events: int, upcoming_tournaments: int, pending_approvals: int}
     */
    public function stats(Club $club): array
    {
        return [
            'total_players' => $club->memberships()->where('status', '!=', MembershipStatus::Rejected)->count(),
            'active_events' => 0,
            'upcoming_tournaments' => 0,
            'pending_approvals' => $club->memberships()->where('status', MembershipStatus::Pending)->count(),
        ];
    }

    /**
     * A club's own report: its roster by category, its membership pipeline,
     * its standing with ABCIN, and its own revenue (registration/renewal/
     * dues paid to it) by month for the last year — everything meaningful
     * at single-club scope, as opposed to the platform-wide admin report.
     */
    public function report(Club $club): array
    {
        $playersByCategory = $club->memberships()
            ->where('memberships.status', MembershipStatus::Approved)
            ->join('players', 'players.id', '=', 'memberships.player_id')
            ->selectRaw('players.category, count(*) as total')
            ->groupBy('players.category')
            ->pluck('total', 'category');

        $months = collect(range(11, 0))->map(fn ($offset) => now()->subMonths($offset)->startOfMonth());

        $revenueByMonth = $months->map(function ($month) use ($club) {
            $total = $club->payments()
                ->where('status', PaymentStatus::Completed->value)
                ->whereYear('completed_at', $month->year)
                ->whereMonth('completed_at', $month->month)
                ->sum('amount');

            return ['period' => $month->format('Y-m'), 'amount' => (int) $total];
        });

        return [
            'players_by_category' => [
                'active' => (int) ($playersByCategory['active'] ?? 0),
                'veteran' => (int) ($playersByCategory['veteran'] ?? 0),
            ],
            'memberships' => [
                'approved' => $club->memberships()->where('status', MembershipStatus::Approved)->count(),
                'pending' => $club->memberships()->where('status', MembershipStatus::Pending)->count(),
            ],
            'standing' => [
                'in_good_standing' => $this->paymentService->isInGoodStanding($club),
                'standing_reason' => $this->paymentService->standingReason($club),
            ],
            'revenue_by_month' => $revenueByMonth->values()->all(),
        ];
    }

    /**
     * A Coordinator's own report — the same shape as report() above, but
     * aggregated across every club in its zone instead of one club, plus a
     * small per-club directory so the coordinator can see which of its
     * clubs stand where.
     *
     * @param  list<string>  $states
     * @return array<string, mixed>
     */
    public function zoneReport(array $states): array
    {
        $clubs = Club::query()->whereIn('state', $states)->get();
        $clubIds = $clubs->pluck('id');

        $playersByCategory = Membership::query()
            ->whereIn('club_id', $clubIds)
            ->where('memberships.status', MembershipStatus::Approved)
            ->join('players', 'players.id', '=', 'memberships.player_id')
            ->selectRaw('players.category, count(*) as total')
            ->groupBy('players.category')
            ->pluck('total', 'category');

        $months = collect(range(11, 0))->map(fn ($offset) => now()->subMonths($offset)->startOfMonth());

        $revenueByMonth = $months->map(function ($month) use ($clubIds) {
            $total = Payment::query()
                ->whereIn('club_id', $clubIds)
                ->where('status', PaymentStatus::Completed->value)
                ->whereYear('completed_at', $month->year)
                ->whereMonth('completed_at', $month->month)
                ->sum('amount');

            return ['period' => $month->format('Y-m'), 'amount' => (int) $total];
        });

        return [
            'clubs_count' => $clubs->count(),
            'players_by_category' => [
                'active' => (int) ($playersByCategory['active'] ?? 0),
                'veteran' => (int) ($playersByCategory['veteran'] ?? 0),
            ],
            'memberships' => [
                'approved' => Membership::whereIn('club_id', $clubIds)->where('status', MembershipStatus::Approved)->count(),
                'pending' => Membership::whereIn('club_id', $clubIds)->where('status', MembershipStatus::Pending)->count(),
            ],
            'revenue_by_month' => $revenueByMonth->values()->all(),
            'clubs' => $clubs->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'state' => $club->state,
                'status' => $club->status->value,
                'in_good_standing' => $this->paymentService->isInGoodStanding($club),
            ])->values()->all(),
        ];
    }

    /**
     * Add a member from the club dashboard. Reuses an existing player with
     * the same email (so one person isn't duplicated across clubs),
     * otherwise creates a new player record.
     *
     * Only the owning club (or a Super Admin acting on its behalf) can call
     * this — see ClubPolicy::addMembers — so there's no one left who still
     * needs to decide: the membership is approved immediately rather than
     * sitting in the club's own queue waiting for the club to approve
     * itself. That queue stays for the one case that genuinely needs a
     * decision: a player requesting to join on their own (see
     * PlayerService::requestMembership).
     *
     * @param  array<string, mixed>  $data  validated StoreMemberRequest data
     *
     * @throws \InvalidArgumentException
     */
    public function addMember(Club $club, array $data): Membership
    {
        return DB::transaction(function () use ($club, $data) {
            $player = isset($data['email'])
                ? Player::where('email', $data['email'])->first()
                : null;

            $player ??= Player::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'gender' => $data['gender'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'category' => $data['category'] ?? null,
                'status' => 'pending',
            ]);

            // The passport the club uploads with the membership. Only fills a
            // blank: a player who added themselves somewhere else already owns
            // their photo, and a second club shouldn't overwrite it.
            if (isset($data['photo']) && ! $player->photo_path) {
                $player->photo_path = $this->files->storePublic($data['photo'], 'players/'.$player->id);
                $player->save();
            }

            $type = MembershipType::from($data['type'] ?? MembershipType::Primary->value);

            $this->assertCanJoin($player, $club, $type, $this->transferWindows);

            $membership = $club->memberships()->create([
                'player_id' => $player->id,
                'type' => $type,
                'status' => MembershipStatus::Approved,
                'approved_at' => now(),
            ]);

            Log::info("Member added: player {$player->id} to club {$club->id} ({$type->value})");

            return $membership->load('player');
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateMemberRequest data
     *
     * @throws \InvalidArgumentException
     */
    public function updateMember(Membership $membership, array $data): Membership
    {
        return DB::transaction(function () use ($membership, $data) {
            $player = $membership->player;
            $oldPhoto = $player->photo_path;
            $newPhoto = null;

            $playerFields = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'gender', 'date_of_birth', 'category']));
            if ($playerFields !== []) {
                $player->update($playerFields);
            }

            // A new passport replaces the old one, same as the club's logo.
            if (isset($data['photo'])) {
                $player->photo_path = $newPhoto = $this->files->storePublic($data['photo'], 'players/'.$player->id);
                $player->save();
            }

            if (isset($data['type']) && $data['type'] !== $membership->type->value) {
                $type = MembershipType::from($data['type']);
                $this->assertTypeFree($membership->player, $type, $membership->id);
                $membership->update(['type' => $type]);
            }

            if ($newPhoto !== null) {
                $this->files->deletePublic($oldPhoto);
            }

            Log::info("Member updated: membership {$membership->id}");

            return $membership->fresh('player');
        });
    }

    public function removeMember(Membership $membership): void
    {
        $membership->delete();

        Log::info("Member removed: membership {$membership->id} from club {$membership->club_id}");
    }

    // --- CR-11: public clubs list -----------------------------------------

    /**
     * Active clubs only — a pending or suspended club has no business
     * being visible to a logged-out visitor.
     *
     * @param  array{search?: string|null, state?: string|null, per_page?: int|null}  $filters
     */
    public function publicList(array $filters): LengthAwarePaginator
    {
        return Club::query()
            ->where('status', ClubStatus::Active)
            ->withCount(['memberships as members_count' => fn ($q) => $q->where('status', '!=', MembershipStatus::Rejected)])
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function publicShow(int $id): Club
    {
        return Club::where('status', ClubStatus::Active)
            ->withCount(['memberships as members_count' => fn ($q) => $q->where('status', '!=', MembershipStatus::Rejected)])
            ->with(['officials' => fn ($q) => $q->where('show_publicly', true)->orderBy('sort_order')])
            ->findOrFail($id);
    }

    /**
     * Counts of a club's roster by category and gender, for the public club
     * page. Aggregates only — no names, and nothing a visitor couldn't
     * already work out from the roster itself, which is public via
     * GET /public/players?club=.
     *
     * Players who never had a category or gender recorded are reported as
     * their own bucket rather than dropped, so the parts add up to the
     * members_count shown beside them.
     *
     * @return array{by_category: array<string, int>, by_gender: array<string, int>}
     */
    public function publicMemberStats(Club $club): array
    {
        $tally = function (string $column, string $blankLabel) use ($club) {
            $rows = Player::query()
                ->join('memberships', 'memberships.player_id', '=', 'players.id')
                ->where('memberships.club_id', $club->id)
                ->where('memberships.status', '!=', MembershipStatus::Rejected)
                ->selectRaw("players.{$column} as bucket, COUNT(DISTINCT players.id) as total")
                ->groupBy('bucket')
                ->get();

            $totals = [];
            foreach ($rows as $row) {
                // '' on imported rows, NULL on self-registered ones — SQL
                // groups those separately, so fold and ADD rather than key.
                $label = ((string) ($row->bucket ?? '')) === '' ? $blankLabel : (string) $row->bucket;
                $totals[$label] = ($totals[$label] ?? 0) + (int) $row->total;
            }

            arsort($totals);

            return $totals;
        };

        return [
            'by_category' => $tally('category', 'Not recorded'),
            'by_gender' => $tally('gender', 'Not recorded'),
        ];
    }

    // --- CR-12: club excos --------------------------------------------------

    /**
     * @param  array<string, mixed>  $data  validated StoreClubOfficialRequest data
     */
    public function addOfficial(Club $club, array $data): ClubOfficial
    {
        $folder = self::folder($club).'/officials';

        $official = $club->officials()->create([
            'name' => $data['name'],
            'role' => $data['role'],
            'title' => $data['title'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'show_publicly' => $data['show_publicly'] ?? true,
            'photo_path' => $this->storeIfPresent($data['photo'] ?? null, $folder, public: true),
            'id_document_path' => $this->storeIfPresent($data['id_document'] ?? null, $folder),
        ]);

        Log::info("Club official added: {$official->id} to club {$club->id}");

        return $official;
    }

    /**
     * @param  array<string, mixed>  $data  validated UpdateClubOfficialRequest data
     */
    public function updateOfficial(ClubOfficial $official, array $data): ClubOfficial
    {
        $oldPhoto = $official->photo_path;
        $oldIdDocument = $official->id_document_path;
        $newPhotoPath = null;
        $newIdDocumentPath = null;

        $official->fill(array_intersect_key($data, array_flip(['name', 'role', 'title', 'phone', 'address', 'sort_order', 'show_publicly'])));

        if (isset($data['photo'])) {
            $folder = self::folder($official->club).'/officials';
            $official->photo_path = $newPhotoPath = $this->files->storePublic($data['photo'], $folder);
        }

        if (isset($data['id_document'])) {
            $folder = self::folder($official->club).'/officials';
            $official->id_document_path = $newIdDocumentPath = $this->files->storePrivate($data['id_document'], $folder);
        }

        $official->save();

        if ($newPhotoPath !== null) {
            $this->files->deletePublic($oldPhoto);
        }

        if ($newIdDocumentPath !== null) {
            $this->files->deletePrivate($oldIdDocument);
        }

        Log::info("Club official updated: {$official->id}");

        return $official->fresh();
    }

    public function removeOfficial(ClubOfficial $official): void
    {
        $photo = $official->photo_path;
        $idDocument = $official->id_document_path;
        $official->delete();
        $this->files->deletePublic($photo);
        $this->files->deletePrivate($idDocument);

        Log::info("Club official removed: {$official->id} from club {$official->club_id}");
    }

    private function storeIfPresent(?UploadedFile $file, string $directory, bool $public = false): ?string
    {
        if ($file === null) {
            return null;
        }

        return $public
            ? $this->files->storePublic($file, $directory)
            : $this->files->storePrivate($file, $directory);
    }
}
