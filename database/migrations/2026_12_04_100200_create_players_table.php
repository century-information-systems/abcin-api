<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Minimal players table, created in M3 so a club's "Add Member" has a real
 * player row to point at. M4 extends this table (registration wizard, NIN
 * verification, linking a user account) rather than replacing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table) {
            $table->id();
            // Player's own login account — null for members a club added who
            // haven't registered themselves yet (M4 links them up).
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('player_code')->nullable()->unique(); // e.g. "P-2026-001"
            $table->string('name');
            $table->string('email')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('gender')->nullable(); // male | female
            $table->date('date_of_birth')->nullable();
            $table->string('nin')->nullable()->unique();
            $table->string('category')->nullable(); // active | veteran | junior
            $table->string('status')->default('pending')->index(); // pending | active | suspended
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
