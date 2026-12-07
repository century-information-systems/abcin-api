<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Renamed from monthly_dues_kobo now that a club picks its own cadence
 * (default yearly) rather than dues always being monthly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->renameColumn('monthly_dues_kobo', 'dues_amount_kobo');
        });

        Schema::table('clubs', function (Blueprint $table) {
            $table->string('dues_cadence')->default('yearly')->after('dues_amount_kobo'); // monthly | yearly
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn('dues_cadence');
        });

        Schema::table('clubs', function (Blueprint $table) {
            $table->renameColumn('dues_amount_kobo', 'monthly_dues_kobo');
        });
    }
};
