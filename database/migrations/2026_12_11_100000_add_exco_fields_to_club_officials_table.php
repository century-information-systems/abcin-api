<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CR-12 — club excos get a public-facing presence: a free-text title
 * (for OfficialRole::Other, or a more specific title alongside a role),
 * a photo, a display order, and a flag so a club can keep an official
 * off its public page without deleting the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_officials', function (Blueprint $table) {
            $table->string('title')->nullable()->after('role');
            $table->string('photo_path')->nullable()->after('id_document_path');
            $table->unsignedInteger('sort_order')->default(0)->after('photo_path');
            $table->boolean('show_publicly')->default(true)->after('sort_order');
        });
    }

    public function down(): void
    {
        Schema::table('club_officials', function (Blueprint $table) {
            $table->dropColumn(['title', 'photo_path', 'sort_order', 'show_publicly']);
        });
    }
};
