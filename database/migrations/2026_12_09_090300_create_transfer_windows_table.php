<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A player's first club is never a "transfer" — it's just joining — and is
 * always allowed. Only changing or adding to an existing primary club is
 * gated to these windows (TransferWindowService::isOpen()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_windows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // dateTime, not timestamp — MySQL's legacy implicit-default
            // rule for a second TIMESTAMP NOT NULL column (without
            // explicit_defaults_for_timestamp=ON) rejects a zero-date
            // default under strict mode, so closes_at failed to create.
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_windows');
    }
};
