<?php

declare(strict_types=1);

use App\Models\Club;
use App\Models\Coordinator;
use App\Models\Tournament;
use Illuminate\Database\Migrations\Migration;

/**
 * Three spellings of the FCT had grown up across the stack before the state
 * columns were validated against App\Support\NigerianStates: the canonical
 * one, "Abuja (FCT)" from the seeders, and "FCT - Abuja" from a hardcoded
 * list on the web side.
 *
 * Rows carrying the old spellings would now fail validation the next time
 * anyone saved them, which would strand a club on its own edit form. This
 * brings existing data in line with the rule.
 */
return new class extends Migration
{
    private const CANONICAL = 'Abuja Federal Capital Territory';

    private const LEGACY = ['Abuja (FCT)', 'FCT - Abuja', 'FCT', 'Abuja'];

    public function up(): void
    {
        foreach ([Club::class, Tournament::class, Coordinator::class] as $model) {
            $model::whereIn('state', self::LEGACY)->update(['state' => self::CANONICAL]);
        }
    }

    public function down(): void
    {
        // Not reversible: the original spelling of each row isn't recorded,
        // and all of them meant the same place.
    }
};
