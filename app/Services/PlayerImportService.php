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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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
 * history, not a live transfer). An unmatched club name becomes a new
 * pending, unclaimed club (no user_id) rather than losing the row. NIN is
 * left empty — these players sit unverified until they supply one
 * themselves, per the self-registration-only NIN rule.
 */
class PlayerImportService
{
    /** @var array<string, Club> normalized name => Club, cached for one import run */
    private array $clubCache = [];

    /**
     * @return array{created: int, matched: int, memberships: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importFromFile(string $path, ?Club $onlyClub = null): array
    {
        $rows = $this->readRows($path);

        return $this->importRows($rows, $onlyClub);
    }

    /**
     * @param  list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>  $rows
     * @return array{created: int, matched: int, memberships: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importRows(array $rows, ?Club $onlyClub = null): array
    {
        $this->clubCache = [];
        $created = 0;
        $matched = 0;
        $membershipsMade = 0;
        $skipped = [];

        foreach ($rows as $index => $row) {
            try {
                DB::transaction(function () use ($row, $onlyClub, &$created, &$matched, &$membershipsMade) {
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
                        $club = $this->resolveClub($primaryName);
                        $membershipsMade += $this->attachMembership($player, $club, MembershipType::Primary) ? 1 : 0;
                    }

                    if ($secondaryName !== '' && strcasecmp($secondaryName, $primaryName) !== 0) {
                        $club = $this->resolveClub($secondaryName);
                        $membershipsMade += $this->attachMembership($player, $club, MembershipType::Secondary) ? 1 : 0;
                    }
                });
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
    private function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return $this->readCsv($path);
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $data = $sheet->toArray(null, true, true, false);
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($data) ?? []);

        $rows = [];
        foreach ($data as $line) {
            $row = array_combine($header, array_pad($line, count($header), ''));
            $rows[] = [
                'name' => (string) ($row['name'] ?? ''),
                'primary_club' => (string) ($row['primary_club'] ?? ''),
                'secondary_club' => (string) ($row['secondary_club'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim($h)), fgetcsv($handle) ?: []);
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            $row = array_combine($header, array_pad($line, count($header), ''));
            $rows[] = [
                'name' => (string) ($row['name'] ?? ''),
                'primary_club' => (string) ($row['primary_club'] ?? ''),
                'secondary_club' => (string) ($row['secondary_club'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
            ];
        }

        fclose($handle);

        return $rows;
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

    /** Matches an existing club by a normalized name, or creates a pending unclaimed one. */
    private function resolveClub(string $rawName): Club
    {
        $key = $this->normalizeClubName($rawName);

        if (isset($this->clubCache[$key])) {
            return $this->clubCache[$key];
        }

        if (empty($this->clubCache)) {
            foreach (Club::all() as $club) {
                $this->clubCache[$this->normalizeClubName($club->name)] = $club;
            }
        }

        if (isset($this->clubCache[$key])) {
            return $this->clubCache[$key];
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

        $this->clubCache[$key] = $club;

        return $club;
    }

    /**
     * Upper-case, strip punctuation, collapse whitespace, then expand the
     * common "BC" abbreviation so "GOMBE BC" and "GOMBE BADMINTON CLUB"
     * land on the same key.
     */
    private function normalizeClubName(string $name): string
    {
        $upper = Str::upper(trim($name));
        $stripped = preg_replace('/[^A-Z0-9\s]/', '', $upper) ?? $upper;
        $collapsed = trim(preg_replace('/\s+/', ' ', $stripped) ?? $stripped);

        return (string) preg_replace('/\bBC\b/', 'BADMINTON CLUB', $collapsed);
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
