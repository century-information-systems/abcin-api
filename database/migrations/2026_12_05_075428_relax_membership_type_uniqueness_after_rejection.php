<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M5 — a rejected membership stays in the table rather than being deleted
 * (so the club can see why), but `unique(player_id, type)` didn't exclude
 * rejected rows: once a request was rejected, that player could never
 * request that type (primary/secondary) again, at any club, which defeats
 * the point of keeping the row instead of deleting it. The "at most one
 * active primary and one active secondary" rule now lives entirely in
 * EnforcesMembershipRules (filtered to pending/approved); the DB only
 * still guards against the exact same (player, club) pair twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropUnique(['player_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->unique(['player_id', 'type']);
        });
    }
};
