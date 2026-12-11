<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brackets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_event_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('format');
            $table->string('status')->default('draft');
            $table->boolean('knockout_seeded')->default(false);
            $table->timestamps();
        });
        Schema::create('bracket_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bracket_id')->constrained()->cascadeOnDelete();
            $table->string('side');
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('slot');
            $table->string('group_name')->nullable();
            $table->foreignId('entry_a_id')->nullable()->constrained('event_entries');
            $table->foreignId('entry_b_id')->nullable()->constrained('event_entries');
            $table->foreignId('winner_entry_id')->nullable()->constrained('event_entries');
            $table->string('score')->nullable();
            $table->string('outcome')->nullable();
            $table->foreignId('next_match_id')->nullable();
            $table->foreignId('loser_next_match_id')->nullable();
            $table->boolean('is_bye')->default(false);
            $table->timestamps();
            $table->unique(['bracket_id', 'side', 'round', 'slot']);
        });
        Schema::create('game_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bracket_match_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('tournament_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->json('side_a');
            $table->json('side_b');
            $table->string('score');
            $table->string('winner');
            $table->string('outcome');
            $table->date('played_on');
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_results');
        Schema::dropIfExists('bracket_matches');
        Schema::dropIfExists('brackets');
    }
};
