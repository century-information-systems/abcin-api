<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Player;
use App\Services\PlayerImportService;
use Illuminate\Database\Seeder;

/**
 * Seeds the real ABCIN veterans + active rosters (879 players, ~280 clubs)
 * from the committed CSV fixtures, through the exact same
 * `PlayerImportService` the live upload endpoints use — so the seeded data
 * and a club's own upload can never diverge in behaviour. Safe to run
 * repeatedly: the service dedupes players by phone/name and skips a
 * membership that already exists, so re-seeding just reports matches
 * instead of creating duplicates.
 */
class AbcinRosterSeeder extends Seeder
{
    public function run(): void
    {
        if (Player::where('phone', '09052062731')->exists()) {
            return; // first row of veterans.csv — already seeded
        }

        $service = app(PlayerImportService::class);

        $veterans = $service->importFromFile(database_path('seeders/data/veterans.csv'));
        $this->report('Veterans', $veterans);

        $active = $service->importFromFile(database_path('seeders/data/active.csv'));
        $this->report('Active', $active);
    }

    /**
     * @param  array{created: int, matched: int, memberships: int, skipped: list<array{row: int, reason: string}>}  $report
     */
    private function report(string $label, array $report): void
    {
        $this->command?->info(sprintf(
            '%s roster: %d created, %d matched, %d memberships, %d skipped.',
            $label, $report['created'], $report['matched'], $report['memberships'], count($report['skipped']),
        ));

        foreach ($report['skipped'] as $skip) {
            $this->command?->warn("  row {$skip['row']}: {$skip['reason']}");
        }
    }
}
