<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PlayerImportService;
use Illuminate\Console\Command;

/**
 * One-time catch-up for players imported before PlayerImportService gave
 * every imported player a login (the original roster seed predates that
 * feature) — gives each of them an account the same way a fresh import row
 * gets one today: password = their own phone number, forced to change it
 * on first login.
 */
class BackfillPlayerLogins extends Command
{
    protected $signature = 'players:backfill-logins';

    protected $description = 'Create a login for every imported player who has a phone but no account yet';

    public function handle(PlayerImportService $playerImport): int
    {
        $report = $playerImport->backfillMissingLogins();

        $this->info("Created {$report['created']} logins, skipped {$report['skipped']} (no usable phone).");

        return self::SUCCESS;
    }
}
