<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M9 — one row per player per match (a win against an opponent mirrors a
 * loss row for that opponent when they're also an ABCIN player; see
 * RankingService::recordMatch). Rankings are never stored — they're always
 * computed live by aggregating points from this table, grouped by category.
 *
 * `tournament_name` is deliberately free text, not a foreign key: M10
 * (which comes after this module) owns the real Tournament/bracket model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('player_id')->constrained('players')->cascadeOnDelete();
            // Null when the opponent isn't a registered ABCIN player.
            $table->foreignId('opponent_id')->nullable()->constrained('players')->nullOnDelete();
            $table->string('opponent_name');
            // Snapshot of the player's category at the time of the match —
            // same reasoning as Payment snapshotting its amount.
            $table->string('category');
            $table->string('result'); // win | loss
            $table->unsignedInteger('points');
            $table->string('tournament_name')->nullable();
            $table->date('played_on');
            $table->foreignId('recorded_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['category', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_results');
    }
};
