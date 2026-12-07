<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * photo_path: optional passport photo, public disk (shown in listings).
 * verified_at/verified_by: PlayerService::verify() (renamed from
 * approve()) sets these — ABCIN verifying a player's identity (requires a
 * NIN on file) is a distinct step from a club approving their membership.
 * Junior is removed from PlayerCategory (only Active/Veteran remain, per
 * the real ABCIN roster); any existing junior rows become active.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('nin');
            $table->timestamp('verified_at')->nullable()->after('status');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
        });

        DB::table('players')->where('category', 'junior')->update(['category' => 'active']);
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['photo_path', 'verified_at']);
        });
    }
};
