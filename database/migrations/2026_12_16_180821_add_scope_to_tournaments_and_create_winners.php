<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Local vs international tournaments, and the champions of past ones.
 *
 * `tournament_winners` is deliberately separate from the bracket result
 * (matches.winner_entry_id). A bracket only knows about tournaments ABCIN ran
 * through this system; a championship from 2019 that is being recorded for
 * the archive has no entries, no draw and no match rows, but it does have a
 * champion and a photo. Winners are also the thing the public pages show,
 * which should not require walking a draw to find.
 *
 * `position` is 1 for every row today (only champions are captured), but the
 * column exists so runners-up can be added without a second migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->string('scope')->default('local')->index()->after('status');
        });

        Schema::create('tournament_winners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            // Null for a tournament recorded as a whole rather than per event.
            $table->foreignId('tournament_event_id')->nullable()->constrained()->nullOnDelete();
            // Null for a champion who was never an ABCIN player — an
            // international winner, or someone from before the registry.
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->string('player_name');
            $table->string('partner_name')->nullable();
            $table->string('club_name')->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedTinyInteger('position')->default(1);
            $table->string('note')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['tournament_id', 'position', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_winners');

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('scope');
        });
    }
};
