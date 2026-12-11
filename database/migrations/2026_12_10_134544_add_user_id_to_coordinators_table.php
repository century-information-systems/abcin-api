<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A Coordinator starts as a public bio listing with no login (same as an
 * imported Club/Player before it's claimed). Assigning a login turns the
 * same row into a real, zone-scoped account — same "the record IS the
 * login, once claimed" pattern already used for clubs.user_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coordinators', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('coordinators', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
