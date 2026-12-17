<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The outcome of the TruztCube NIN lookup that now sits in front of
 * PlayerService::verify(). Separate from `verified_at`/`verified_by`, which
 * stay the record of the human decision: an admin still presses Verify, this
 * is what the identity service said when they did.
 *
 * `nin_verification_data` holds only the handful of biographic fields the
 * name/DOB comparison uses plus the provider's own request ids — never the
 * base64 face and signature images the raw response also carries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->timestamp('nin_verified_at')->nullable()->after('verified_by');
            $table->string('nin_verification_status')->nullable()->after('nin_verified_at');
            $table->json('nin_verification_data')->nullable()->after('nin_verification_status');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn(['nin_verified_at', 'nin_verification_status', 'nin_verification_data']);
        });
    }
};
