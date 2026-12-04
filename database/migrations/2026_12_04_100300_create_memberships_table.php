<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A player's membership of a club. "Members" in the Club dashboard are rows
 * here. A player has at most one primary and one secondary membership
 * (enforced by the unique index on player_id + type), and can't join the
 * same club twice (player_id + club_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // primary | secondary
            $table->string('status')->default('pending')->index(); // pending | approved | rejected
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['player_id', 'type']);
            $table->unique(['player_id', 'club_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
