<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M6 — ABCIN's own zonal/state coordinators (its organizational structure,
 * not a club or a Spatie role). No login account; Super Admin maintains
 * the directory and can email one directly from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coordinators', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role'); // e.g. "Zonal Coordinator", "State Rep" — free text, no fixed list yet
            $table->string('zone');
            $table->string('state')->nullable();
            $table->string('email');
            $table->string('phone')->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coordinators');
    }
};
