<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\PlayerCategory;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use App\Support\ClubKeyIndex;
use App\Support\ClubNameNormalizer;
use App\Support\ImportHeader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Bulk player import — both the live upload endpoints and AbcinRosterSeeder
 * run through this one service, so they can never diverge. Rows are
 * `name, primary_club, secondary_club, phone, category` (the shape the
 * real ABCIN roster lists already use).
 *
 * These are existing, known club members, not people applying to join — so
 * memberships are created `approved` directly (no club/ABCIN decision
 * needed) and the transfer-window gate doesn't apply (this is recording
 * history, not a live transfer). NIN is left empty — these players sit
 * unverified until they supply one themselves, per the self-registration-
 * only NIN rule.
 *
 * Whether an unmatched club name on a row becomes a new pending, unclaimed
 * club depends on the caller: $allowNewClubs=false (a strict "player list"
 * upload) skips the membership instead of creating anything; $excludedClubNames
 * (from the admin's combined-import confirmation step, see previewRows())
 * blocks specific names from being created even when $allowNewClubs is true.
 */
class PlayerImportService
{
    /** Club lookup across spelling variants, rebuilt for each import run. */
    private ClubKeyIndex $clubCache;

    /**
     * @return array{created: int, matched: int, memberships: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importFromFile(
        string $path,
        ?Club $onlyClub = null,
        array $excludedClubNames = [],
        bool $allowNewClubs = true,
    ): array {
        $rows = $this->readRows($path);

        return $this->importRows($rows, $onlyClub, $excludedClubNames, $allowNewClubs);
    }

    /**
     * Dry run: resolves every row's club names against what already exists
     * and reports which are new, without writing anything. Drives the
     * combined-import "keep these new clubs?" confirmation dialog.
     *
     * @return array{matched_clubs: list<string>, new_clubs: list<string>}
     */
    public function previewFromFile(string $path): array
    {
        return $this->previewRows($this->readRows($path));
    }

    /**
     * @param  list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>  $rows
     * @return array{matched_clubs: list<string>, new_clubs: list<string>}
     */
    public function previewRows(array $rows): array
    {
        $this->loadClubCache();

        $matched = [];
        $new = [];

        foreach ($rows as $row) {
            foreach (['primary_club', 'secondary_club'] as $field) {
                $raw = trim((string) ($row[$field] ?? ''));

                if ($raw === '') {
                    continue;
                }

                $hit = $this->clubCache->find($raw);

                if ($hit !== null) {
                    $matched[ClubNameNormalizer::normalize($hit->name)] ??= $raw;
                } else {
                    // Keyed by the normalized name, so two spellings of a club
                    // that is NOT yet in the system still preview as one new
                    // club rather than two.
                    $new[ClubNameNormalizer::normalize($raw)] ??= $raw;
                }
            }
        }

        return [
            'matched_clubs' => array_values($matched),
            'new_clubs' => array_values($new),
        ];
    }

    /**
     * @param  list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>  $rows
     * @return array{created: int, matched: int, memberships: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importRows(
        array $rows,
        ?Club $onlyClub = null,
        array $excludedClubNames = [],
        bool $allowNewClubs = true,
    ): array {
        $this->clubCache = new ClubKeyIndex;
        $created = 0;
        $matched = 0;
        $membershipsMade = 0;
        $skipped = [];

        $excludedNormalized = array_flip(array_map(
            fn (string $name) => ClubNameNormalizer::normalize($name),
            $excludedClubNames,
        ));

        foreach ($rows as $index => $row) {
            try {
                $skippedClubs = [];

                DB::transaction(function () use ($row, $onlyClub, $allowNewClubs, $excludedNormalized, &$created, &$matched, &$membershipsMade, &$skippedClubs) {
                    $name = trim((string) ($row['name'] ?? ''));

                    if ($name === '') {
                        throw new \InvalidArgumentException('Missing player name.');
                    }

                    $phone = $this->normalizePhone((string) ($row['phone'] ?? ''));
                    $category = PlayerCategory::tryFrom(strtolower(trim((string) ($row['category'] ?? '')))) ?? PlayerCategory::Active;

                    $player = $phone ? Player::where('phone', $phone)->first() : null;
                    $player ??= Player::where('name', $name)->whereNull('user_id')->first();

                    if ($player) {
                        $matched++;

                        // Fill blanks the row can answer, so re-running an
                        // import repairs a player rather than just counting
                        // them as matched — an earlier upload that dropped the
                        // phone column left these empty. Blanks only: a value
                        // someone has since corrected by hand is never
                        // overwritten by a stale sheet.
                        $backfill = array_filter([
                            'phone' => $player->phone ? null : $phone,
                            'category' => $player->category ? null : $category->value,
                        ]);

                        if ($backfill !== []) {
                            $player->forceFill($backfill)->save();
                        }
                    } else {
                        $player = Player::create([
                            'name' => $name,
                            'phone' => $phone,
                            'category' => $category->value,
                            'status' => 'pending',
                        ]);
                        $created++;
                    }

                    if (! $player->user_id && $phone) {
                        $this->createLoginForImportedPlayer($player, $name, $phone);
                    }

                    if ($onlyClub) {
                        $membershipsMade += $this->attachMembership($player, $onlyClub, MembershipType::Primary) ? 1 : 0;

                        return;
                    }

                    $primaryName = trim((string) ($row['primary_club'] ?? ''));
                    $secondaryName = trim((string) ($row['secondary_club'] ?? ''));

                    if ($primaryName !== '') {
                        $club = $this->resolveClub($primaryName, $excludedNormalized, $allowNewClubs);

                        if ($club) {
                            $membershipsMade += $this->attachMembership($player, $club, MembershipType::Primary) ? 1 : 0;
                        } else {
                            $skippedClubs[] = $primaryName;
                        }
                    }

                    if ($secondaryName !== '' && strcasecmp($secondaryName, $primaryName) !== 0) {
                        $club = $this->resolveClub($secondaryName, $excludedNormalized, $allowNewClubs);

                        if ($club) {
                            $membershipsMade += $this->attachMembership($player, $club, MembershipType::Secondary) ? 1 : 0;
                        } else {
                            $skippedClubs[] = $secondaryName;
                        }
                    }
                });

                foreach ($skippedClubs as $clubName) {
                    $skipped[] = ['row' => $index + 1, 'reason' => "Club not imported, so membership skipped: {$clubName}"];
                }
            } catch (\Throwable $e) {
                $skipped[] = ['row' => $index + 1, 'reason' => $e->getMessage()];
            }
        }

        Log::info("Player import: {$created} created, {$matched} matched, {$membershipsMade} memberships, ".count($skipped).' skipped.');

        return ['created' => $created, 'matched' => $matched, 'memberships' => $membershipsMade, 'skipped' => $skipped];
    }

    /**
     * @return list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>
     */
    /**
     * @param  array<string, string>  $row
     * @return array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}
     */
    private function shapeRow(array $row): array
    {
        return [
            'name' => $row['name'] ?? '',
            'primary_club' => $row['primary_club'] ?? '',
            'secondary_club' => $row['secondary_club'] ?? '',
            'phone' => $row['phone'] ?? '',
            'category' => $row['category'] ?? '',
        ];
    }

    private function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return $this->readCsv($path);
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $data = $sheet->toArray(null, true, true, false);
        $mapped = ImportHeader::map(array_shift($data) ?? []);

        $rows = [];
        foreach ($data as $line) {
            $rows[] = $this->shapeRow(ImportHeader::combine($mapped, $line));
        }

        return $rows;
    }

    /**
     * @return list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $mapped = ImportHeader::map(fgetcsv($handle) ?: []);
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            $rows[] = $this->shapeRow(ImportHeader::combine($mapped, $line));
        }

        fclose($handle);

        return $rows;
    }

    /**
     * One-time catch-up for players imported before login-creation existed
     * on this import path (the original roster seed predates it): every
     * `Player` with a phone and no account gets one, exactly as a fresh
     * import row would today.
     *
     * @return array{created: int, skipped: int}
     */
    public function backfillMissingLogins(): array
    {
        $created = 0;
        $skipped = 0;

        Player::whereNull('user_id')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->chunkById(200, function ($players) use (&$created, &$skipped) {
                foreach ($players as $player) {
                    $phone = $this->normalizePhone((string) $player->phone);

                    if (! $phone) {
                        $skipped++;

                        continue;
                    }

                    $this->createLoginForImportedPlayer($player, $player->name, $phone);
                    $created++;
                }
            });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Uploaded players had no way to log in at all — this gives them one
     * immediately: the account's password starts out as their own phone
     * number (hashed), with `must_change_password` set so the first login
     * forces them to pick a real one. If a `User` with this phone already
     * exists (e.g. they were imported twice under slightly different
     * names), reuse it instead of creating a second login for the same
     * phone number.
     */
    private function createLoginForImportedPlayer(Player $player, string $name, string $phone): void
    {
        $user = User::where('phone', $phone)->first();

        if (! $user) {
            $user = User::create([
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make($phone),
                'status' => 'active',
                'must_change_password' => true,
            ]);
            $user->assignRole(Role::Player->value);
        }

        $player->forceFill(['user_id' => $user->id])->save();
    }

    /**
     * Matches an existing club by a normalized name. If there's no match,
     * creates a pending unclaimed one — unless $allowNewClubs is false (a
     * strict "player list" upload) or this exact name was excluded by the
     * admin after reviewing the combined-import preview, in which case it
     * returns null and the caller skips that membership instead.
     */
    private function resolveClub(string $rawName, array $excludedNormalized, bool $allowNewClubs): ?Club
    {
        $this->loadClubCache();

        if ($hit = $this->clubCache->find($rawName)) {
            return $hit;
        }

        $key = ClubNameNormalizer::normalize($rawName);

        if (! $allowNewClubs || isset($excludedNormalized[$key])) {
            return null;
        }

        $club = Club::create([
            'name' => trim($rawName),
            'address' => 'Not provided',
            'chairman_name' => 'Not provided',
            'registration_date' => now()->toDateString(),
            'status' => ClubStatus::Pending,
            // An unmatched name on an import is ABCIN's own roster, not a
            // self-registration — it never owes the ₦60,000 registration fee.
            'is_existing' => true,
        ]);

        $this->clubCache->add($club, $rawName);

        return $club;
    }

    private function loadClubCache(): void
    {
        if (isset($this->clubCache) && ! $this->clubCache->isEmpty()) {
            return;
        }

        $this->clubCache ??= new ClubKeyIndex;

        foreach (Club::all() as $club) {
            $this->clubCache->add($club);
        }
    }

    private function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return $digits !== '' ? $digits : null;
    }

    /** @return bool true if a new membership was created */
    private function attachMembership(Player $player, Club $club, MembershipType $type): bool
    {
        $exists = Membership::where('player_id', $player->id)
            ->where('club_id', $club->id)
            ->exists();

        if ($exists) {
            return false;
        }

        // The one-primary/one-secondary rule still applies, but a second
        // primary from the data just becomes a secondary rather than
        // failing the whole row — the source lists aren't perfectly clean.
        $typeTaken = Membership::where('player_id', $player->id)
            ->where('type', $type->value)
            ->where('status', '!=', MembershipStatus::Rejected->value)
            ->exists();

        if ($typeTaken) {
            $type = $type === MembershipType::Primary ? MembershipType::Secondary : MembershipType::Primary;

            if (Membership::where('player_id', $player->id)->where('type', $type->value)->where('status', '!=', MembershipStatus::Rejected->value)->exists()) {
                return false; // both slots already taken
            }
        }

        Membership::create([
            'player_id' => $player->id,
            'club_id' => $club->id,
            'type' => $type->value,
            'status' => MembershipStatus::Approved->value,
            'approved_at' => now(),
        ]);

        return true;
    }
}
