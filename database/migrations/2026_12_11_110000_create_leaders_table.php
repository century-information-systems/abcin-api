<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CR-13 — ABCIN's own leadership pages (Executive Council, Past
 * Chairmen, Board of Trustees), Content-Manager-owned the same way
 * news articles are: created as a draft (is_published = false) until
 * explicitly published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('group'); // exco | past_chairman | bot
            $table->string('position')->nullable(); // e.g. "President", "Chairman 2015-2018", "Trustee"
            $table->string('photo_path')->nullable();
            $table->text('bio')->nullable();
            $table->date('term_start')->nullable();
            $table->date('term_end')->nullable(); // null = still serving
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['group', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leaders');
    }
};
