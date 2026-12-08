<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CR-9 — distinguishes a club ABCIN already knew about (loaded from the
 * real roster, or added by an admin) from one that registered itself
 * through the platform. An existing club never pays the ₦60,000
 * registration fee — only the ₦50,000 annual renewal, from day one (see
 * PaymentService::hasPaidRegistration()) — fixing a real bug where every
 * club loaded by AbcinRosterSeeder was shown "Pay ₦60,000 registration"
 * and blocked from managing members until it paid a fee that was never
 * supposed to apply to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->boolean('is_existing')->default(false)->after('status');
        });

        // Every club already in the table when this runs predates
        // self-registration-through-Paystack entirely.
        DB::table('clubs')->update(['is_existing' => true]);
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn('is_existing');
        });
    }
};
